<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\User;
use App\Models\WhatsappBroadcast;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappReminderSetting;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsappSchedulingAndRemindersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin Scheduler',
            'email' => 'admin-sched@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'administrator',
            'is_active' => true,
        ]);

        $this->staff = User::create([
            'name' => 'Staff Nurse',
            'email' => 'staff-sched@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'nursing_staff',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_broadcast_defaults_to_extra_safe_6_seconds_and_supports_scheduling(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-28 08:00:00', 'Asia/Kolkata'));

        // Reject past scheduled_at
        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.start'), [
                'title' => 'Past Schedule',
                'scope' => 'custom_numbers',
                'custom_numbers' => '9876543210',
                'message_text' => 'Hello!',
                'scheduled_at' => '2026-12-28T07:00',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['scheduled_at']);

        // Create scheduled campaign without specifying delay_ms -> defaults to 6000ms
        $resp = $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.start'), [
                'title' => 'New Year Eve Greeting',
                'scope' => 'custom_numbers',
                'custom_numbers' => "Sabari: 9876543210\nStaff: 9443322110",
                'message_text' => 'Warm wishes, {patient_name}!',
                'scheduled_at' => '2026-12-28T10:30',
            ])
            ->assertCreated()
            ->assertJsonPath('broadcast.status', WhatsappBroadcast::STATUS_SCHEDULED)
            ->assertJsonPath('broadcast.delay_ms', 6000)
            ->assertJsonPath('broadcast.total_recipients', 2);

        $broadcastId = (int) $resp->json('broadcast.id');

        Http::fake([
            'http://127.0.0.1:3100/send' => Http::sequence()
                ->push(['ok' => true, 'message_id' => 'WA_S1'], 200)
                ->push(['ok' => true, 'message_id' => 'WA_S2'], 200),
        ]);

        // Not due yet at 09:00
        $this->artisan('whatsapp:process-scheduled')->assertSuccessful();
        $this->assertSame(WhatsappBroadcast::STATUS_SCHEDULED, WhatsappBroadcast::findOrFail($broadcastId)->status);
        Http::assertNothingSent();

        // Advance time to 10:31 -> dispatches automatically
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:31:00', 'Asia/Kolkata'));

        // Run directly with sleepBetween=false inside test via service
        $summary = app(\App\Services\WhatsappBroadcastService::class)
            ->processDueScheduledCampaigns(app(\App\Services\WhatsappBridgeService::class), false);

        $this->assertSame(1, $summary['promoted']);
        $this->assertSame(2, $summary['sent']);
        $this->assertSame(0, $summary['failed']);
        $this->assertSame(WhatsappBroadcast::STATUS_COMPLETED, WhatsappBroadcast::findOrFail($broadcastId)->status);
    }

    public function test_admin_can_send_now_or_cancel_scheduled_broadcast_and_non_admin_is_blocked(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-28 08:00:00', 'Asia/Kolkata'));

        $resp = $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.start'), [
                'title' => 'Scheduled Notice',
                'scope' => 'custom_numbers',
                'custom_numbers' => '9876543210',
                'message_text' => 'Reminder notice',
                'scheduled_at' => '2026-12-29T09:00',
            ])
            ->assertCreated();

        $id = (int) $resp->json('broadcast.id');

        $this->actingAs($this->staff)
            ->postJson(route('whatsapp.broadcast.send-now', ['broadcast' => $id]))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.cancel', ['broadcast' => $id]))
            ->assertOk()
            ->assertJsonPath('broadcast.status', WhatsappBroadcast::STATUS_CANCELLED);
    }

    public function test_auto_reminders_send_day_prior_for_review_suture_and_stent_without_duplicates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-28 09:05:00', 'Asia/Kolkata'));

        $setting = WhatsappReminderSetting::current();
        $this->assertSame(6000, $setting->delay_ms);

        // Tomorrow = 2026-12-29
        // 1. Suture removal tomorrow
        $suture = Admission::create([
            'patient_name' => 'MRS. SUTURE PATIENT',
            'uhid' => 'UHID-RM1',
            'ip_no' => '2026/RM1',
            'contact' => '9876500001',
            'format' => 'general',
            'surgery_type' => 'general',
            'diagnosis' => 'HERNIA',
            'procedure_done' => 'Hernioplasty',
            'admission_at' => '2026-12-20 10:00:00',
            'discharge_at' => '2026-12-22 10:00:00',
            'suture_removal_date' => '2026-12-29',
            'follow_up' => 'Review on 29.12.2026 for Suture Removal',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        // 2. Stent removal tomorrow
        Admission::create([
            'patient_name' => 'MR. STENT PATIENT',
            'uhid' => 'UHID-RM2',
            'ip_no' => '2026/RM2',
            'contact' => '9876500002',
            'format' => 'general',
            'surgery_type' => 'urology',
            'diagnosis' => 'URETERIC CALCULUS',
            'procedure_done' => 'URSL with DJ Stent',
            'admission_at' => '2026-11-28 10:00:00',
            'discharge_at' => '2026-11-29 10:00:00',
            'stent_removal_date' => '2026-12-29',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        // 3. Review tomorrow (no suture/stent)
        Admission::create([
            'patient_name' => 'MRS. REVIEW PATIENT',
            'uhid' => 'UHID-RM3',
            'ip_no' => '2026/RM3',
            'contact' => '9876500003',
            'format' => 'general',
            'surgery_type' => 'medical',
            'diagnosis' => 'FEVER',
            'admission_at' => '2026-12-20 10:00:00',
            'discharge_at' => '2026-12-22 10:00:00',
            'follow_up' => 'Review on 29.12.2026',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        // 4. Scheduled for day after tomorrow (must NOT send today)
        Admission::create([
            'patient_name' => 'MRS. LATER PATIENT',
            'uhid' => 'UHID-RM4',
            'ip_no' => '2026/RM4',
            'contact' => '9876500004',
            'format' => 'general',
            'surgery_type' => 'medical',
            'diagnosis' => 'FEVER',
            'admission_at' => '2026-12-20 10:00:00',
            'discharge_at' => '2026-12-22 10:00:00',
            'follow_up' => 'Review on 30.12.2026',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        // Save reminder settings check (non-admin forbidden)
        $this->actingAs($this->staff)
            ->putJson(route('whatsapp.reminders.settings.update'), [
                'enabled' => true,
                'send_time' => '09:00',
                'send_review' => true,
                'send_suture_removal' => true,
                'send_stent_removal' => true,
                'delay_ms' => 6000,
            ])
            ->assertForbidden();

        // Update settings cleanly via admin
        $this->actingAs($this->admin)
            ->putJson(route('whatsapp.reminders.settings.update'), [
                'enabled' => true,
                'send_time' => '09:00',
                'send_review' => true,
                'send_suture_removal' => true,
                'send_stent_removal' => true,
                'delay_ms' => 6000,
            ])
            ->assertOk()
            ->assertJsonPath('preview.pending_count', 3)
            ->assertJsonPath('preview.counts_by_type.suture_removal', 1)
            ->assertJsonPath('preview.counts_by_type.stent_removal', 1)
            ->assertJsonPath('preview.counts_by_type.review', 1);

        Http::fake([
            'http://127.0.0.1:3100/send' => Http::sequence()
                ->push(['ok' => true, 'message_id' => 'WA_R1'], 200)
                ->push(['ok' => true, 'message_id' => 'WA_R2'], 200)
                ->push(['ok' => true, 'message_id' => 'WA_R3'], 200),
        ]);

        $service = app(\App\Services\WhatsappAutoReminderService::class);
        $bridge = app(\App\Services\WhatsappBridgeService::class);

        $firstRun = $service->runDueAutoReminders($bridge, false);
        $this->assertTrue($firstRun['ok']);
        $this->assertSame(3, $firstRun['sent']);
        $this->assertSame(0, $firstRun['failed']);

        // Confirm Tamil stent notice was included for stent removal patient
        $stentLog = WhatsappMessageLog::where('phone_normalized', '919876500002')->firstOrFail();
        $this->assertStringContainsString('ஸ்டெண்ட்', $stentLog->message_text);
        $this->assertSame(WhatsappMessageLog::CATEGORY_FOLLOW_UP, $stentLog->category);

        // Confirm later patient was untouched
        $this->assertDatabaseMissing('whatsapp_message_logs', ['phone_normalized' => '919876500004']);

        // Second run on the same day skips automatically (zero duplicates)
        $secondRun = $service->runDueAutoReminders($bridge, false);
        $this->assertTrue($secondRun['skipped']);
        $this->assertDatabaseCount('whatsapp_message_logs', 3);

        // Even forcing run-now skips already-sent rows
        $forceRun = $this->actingAs($this->admin)
            ->postJson(route('whatsapp.reminders.run-now'))
            ->assertOk()
            ->assertJsonPath('sent', 0)
            ->assertJsonPath('preview.already_sent_count', 3);
        $this->assertDatabaseCount('whatsapp_message_logs', 3);
    }
}
