<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\User;
use App\Models\WhatsappMessageLog;
use App\Services\DocumentPackPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WhatsappIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = User::create([
            'name' => 'MRD Staff Priya',
            'email' => 'priya.wa@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'mrd_staff',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Admin Coordinator',
            'email' => 'admin.wa@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
        ]);
    }

    public function test_phone_normalization_handles_indian_and_international_numbers(): void
    {
        $this->assertSame('919876543210', WhatsappMessageLog::normalizeIndianPhone('9876543210'));
        $this->assertSame('919876543210', WhatsappMessageLog::normalizeIndianPhone('09876543210'));
        $this->assertSame('919876543210', WhatsappMessageLog::normalizeIndianPhone('+91 98765-43210'));
        $this->assertSame('14155552671', WhatsappMessageLog::normalizeIndianPhone('+1 (415) 555-2671'));
        $this->assertSame('', WhatsappMessageLog::normalizeIndianPhone('12345'));
    }

    public function test_authenticated_user_can_view_whatsapp_hub_log_sends_and_filter_history(): void
    {
        $admission = Admission::create([
            'patient_name' => 'MRS. KAVITHA DEVI',
            'uhid' => 'GH-WA-01',
            'ip_no' => '2026/7701',
            'age' => '28',
            'sex' => 'Female',
            'contact' => '9876543210',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'diagnosis' => 'FTND',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->staff->id,
        ]);

        // Log a WhatsApp Web launch via JSON endpoint
        $logResp = $this->actingAs($this->staff)->postJson(route('whatsapp.log'), [
            'phone' => '9876543210',
            'message_text' => '*DISCHARGE INTIMATION* For Mrs. Kavitha Devi',
            'category' => 'discharge_intimation',
            'admission_id' => $admission->id,
            'patient_name' => $admission->patient_name,
            'source' => 'discharge_modal',
        ]);

        $logResp->assertCreated()
            ->assertJsonPath('log.phone_normalized', '919876543210')
            ->assertJsonPath('log.category', 'discharge_intimation');

        $waUrl = (string) $logResp->json('whatsapp_url');
        $this->assertStringStartsWith('https://web.whatsapp.com/send?phone=919876543210&text=', $waUrl);

        // Log a follow-up reminder too
        $this->actingAs($this->staff)->postJson(route('whatsapp.log'), [
            'phone' => '+91 90000 11111',
            'message_text' => 'Kindly visit on Friday for suture removal.',
            'category' => 'follow_up_reminder',
            'admission_id' => $admission->id,
            'source' => 'follow_up_calendar',
        ])->assertCreated();

        // Invalid short phone is rejected cleanly
        $this->actingAs($this->staff)->postJson(route('whatsapp.log'), [
            'phone' => '123',
            'message_text' => 'Test',
            'category' => 'custom',
        ])->assertUnprocessable();

        // View hub and filter logs
        Http::fake([
            'http://127.0.0.1:3100/status' => Http::response([
                'ok' => true,
                'status' => 'disconnected',
                'qr_data_url' => null,
                'connected_user' => null,
                'chats_count' => 0,
            ], 200),
        ]);

        $this->actingAs($this->staff)
            ->get(route('whatsapp.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Whatsapp/Index')
                ->where('metrics.total_sent', 2)
                ->where('metrics.discharge_intimations', 1)
                ->where('metrics.follow_up_reminders', 1)
                ->where('isAdmin', false)
                ->has('bridgeStatus')
                ->has('logs.data', 2)
            );

        $this->actingAs($this->staff)
            ->get(route('whatsapp.index', ['category' => 'follow_up_reminder']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('logs.data', 1)
                ->where('logs.data.0.category', 'follow_up_reminder')
            );
    }

    public function test_only_administrators_can_connect_or_logout_whatsapp_bridge(): void
    {
        Http::fake([
            'http://127.0.0.1:3100/status' => Http::response([
                'ok' => true,
                'status' => 'qr_ready',
                'qr_data_url' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
                'connected_user' => null,
                'chats_count' => 0,
            ], 200),
            'http://127.0.0.1:3100/connect' => Http::response([
                'ok' => true,
                'status' => 'qr_ready',
                'qr_data_url' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
                'connected_user' => null,
                'chats_count' => 0,
            ], 200),
            'http://127.0.0.1:3100/logout' => Http::response([
                'ok' => true,
                'status' => 'logged_out',
                'qr_data_url' => null,
                'connected_user' => null,
                'chats_count' => 0,
            ], 200),
            'http://127.0.0.1:3100/chats*' => Http::response([
                'ok' => true,
                'chats' => [],
                'status' => 'connected',
            ], 200),
            'http://127.0.0.1:3100/messages*' => Http::response([
                'ok' => true,
                'phone' => '919876543210',
                'messages' => [],
            ], 200),
        ]);

        // Non-admin staff cannot connect or unlink device
        $this->actingAs($this->staff)
            ->postJson(route('whatsapp.bridge.connect'))
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->postJson(route('whatsapp.bridge.logout'))
            ->assertForbidden();

        // Authenticated staff can read status, chats, and message history
        $this->actingAs($this->staff)
            ->getJson(route('whatsapp.bridge.status'))
            ->assertOk()
            ->assertJsonPath('status', 'qr_ready');

        $this->actingAs($this->staff)
            ->getJson(route('whatsapp.bridge.chats'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('chats', [])
            ->assertJsonPath('status', 'hospital_only');

        $this->actingAs($this->staff)
            ->getJson(route('whatsapp.bridge.messages', ['phone' => '9876543210']))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('messages', []);

        // Administrator can start QR pairing and unlink device
        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.bridge.connect'))
            ->assertOk()
            ->assertJsonPath('status', 'qr_ready')
            ->assertJsonStructure(['qr_data_url']);

        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.bridge.logout'))
            ->assertOk()
            ->assertJsonPath('status', 'logged_out');
    }

    public function test_authenticated_staff_can_send_in_app_text_official_pdf_and_file_attachments_via_bridge(): void
    {
        $admission = Admission::create([
            'patient_name' => 'MRS. KAVITHA DEVI',
            'uhid' => 'GH-WA-02',
            'ip_no' => '2026/7702',
            'age' => '29',
            'sex' => 'Female',
            'contact' => '9876543210',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'diagnosis' => 'FTND',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->staff->id,
        ]);

        Http::fake([
            'http://127.0.0.1:3100/send' => Http::response([
                'ok' => true,
                'message_id' => 'WA_MSG_001',
                'jid' => '919876543210@s.whatsapp.net',
            ], 200),
        ]);

        // 1. Plain in-app text message
        $this->actingAs($this->staff)
            ->postJson(route('whatsapp.send'), [
                'phone' => '9876543210',
                'message_text' => 'Reminder: Kindly visit OPD tomorrow at 10 AM.',
                'category' => 'follow_up_reminder',
                'admission_id' => $admission->id,
                'patient_name' => $admission->patient_name,
                'source' => 'follow_up_calendar',
            ])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('sent_via', 'bridge')
            ->assertJsonPath('log.status', 'sent')
            ->assertJsonPath('log.delivery_mode', 'bridge');

        // 2. Official generated hospital PDF attached in-app
        $this->mock(DocumentPackPdfService::class, function ($mock) {
            $mock->shouldReceive('resolveDocumentMetadata')
                ->once()
                ->with(DocumentPackPdfService::TYPE_DISCHARGE_SUMMARY_A4, \Mockery::type(Admission::class))
                ->andReturn([
                    'fileName' => 'Discharge_Summary_GH-WA-02.pdf',
                    'title' => 'Discharge Summary',
                ]);
            $mock->shouldReceive('generateWithPlaywright')
                ->once()
                ->with(\Mockery::type(Admission::class), DocumentPackPdfService::TYPE_DISCHARGE_SUMMARY_A4)
                ->andReturn('%PDF-1.4-MOCK-CONTENT');
        });

        $this->actingAs($this->staff)
            ->postJson(route('whatsapp.send'), [
                'phone' => '9876543210',
                'message_text' => '*DISCHARGE SUMMARY*',
                'category' => 'discharge_intimation',
                'admission_id' => $admission->id,
                'attach_pdf' => 'discharge-summary',
                'source' => 'discharge_modal',
            ])
            ->assertCreated()
            ->assertJsonPath('log.status', 'sent')
            ->assertJsonPath('log.attachment_name', 'Discharge_Summary_GH-WA-02.pdf');

        Http::assertSent(function ($request) {
            return str_ends_with($request->url(), '/send')
                && ($request['filename'] ?? null) === 'Discharge_Summary_GH-WA-02.pdf'
                && ($request['document_base64'] ?? null) === base64_encode('%PDF-1.4-MOCK-CONTENT')
                && ($request['mimetype'] ?? null) === 'application/pdf';
        });

        // 3. Custom safe file upload, image preview persistence & blocked executable extension
        Storage::fake('local');
        $pdfFile = UploadedFile::fake()->create('lab_report.pdf', 12, 'application/pdf');
        $pdfResp = $this->actingAs($this->staff)
            ->post(route('whatsapp.send'), [
                'phone' => '9876543210',
                'message_text' => 'Attached lab report.',
                'category' => 'custom',
                'attachment' => $pdfFile,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('log.attachment_name', 'lab_report.pdf')
            ->assertJsonPath('log.attachment_is_image', false);

        $this->assertNotEmpty($pdfResp->json('log.attachment_url'));

        $imgFile = UploadedFile::fake()->image('greeting_preview.png', 160, 120);
        $imgResp = $this->actingAs($this->staff)
            ->post(route('whatsapp.send'), [
                'phone' => '9876543210',
                'message_text' => 'Warm wishes from Guru Hospital!',
                'category' => 'greeting',
                'attachment' => $imgFile,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('log.attachment_name', 'greeting_preview.png')
            ->assertJsonPath('log.attachment_is_image', true);

        $imgUrl = (string) $imgResp->json('log.attachment_url');
        $this->assertNotEmpty($imgUrl);
        $this->actingAs($this->staff)
            ->get($imgUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $badFile = UploadedFile::fake()->create('payload.php', 5, 'application/x-httpd-php');
        $this->actingAs($this->staff)
            ->postJson(route('whatsapp.send'), [
                'phone' => '9876543210',
                'message_text' => 'Blocked file test.',
                'category' => 'custom',
                'attachment' => $badFile,
            ])
            ->assertUnprocessable();
    }

    public function test_disconnected_bridge_returns_bridge_required_and_audits_failed_delivery(): void
    {
        Http::fake([
            'http://127.0.0.1:3100/send' => Http::response([
                'ok' => false,
                'error' => 'WhatsApp device is not linked yet. Scan the QR code inside /whatsapp first.',
            ], 409),
        ]);

        $this->actingAs($this->staff)
            ->postJson(route('whatsapp.send'), [
                'phone' => '9876543210',
                'message_text' => 'Test offline failure tracking.',
                'category' => 'custom',
                'source' => 'whatsapp_hub',
            ])
            ->assertStatus(409)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('bridge_required', true)
            ->assertJsonPath('log.status', 'failed')
            ->assertJsonPath('log.delivery_mode', 'bridge');
    }

    public function test_only_administrators_can_preview_start_and_control_bulk_greetings(): void
    {
        Admission::create([
            'patient_name' => 'MRS. ANITHA',
            'uhid' => 'UHID-B1',
            'ip_no' => '2026/8801',
            'age' => '26',
            'sex' => 'Female',
            'contact' => '9876543210',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'diagnosis' => 'FTND',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        // Duplicate phone on a subsequent admission should merge cleanly
        Admission::create([
            'patient_name' => 'MRS. ANITHA REPEAT',
            'uhid' => 'UHID-B1B',
            'ip_no' => '2026/8802',
            'age' => '26',
            'sex' => 'Female',
            'contact' => '+91 98765 43210',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'diagnosis' => 'FTND',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        Admission::create([
            'patient_name' => 'MR. INVALID PHONE',
            'uhid' => 'UHID-B2',
            'ip_no' => '2026/8803',
            'age' => '40',
            'sex' => 'Male',
            'contact' => '123',
            'format' => 'general',
            'surgery_type' => 'medical',
            'diagnosis' => 'FEVER',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        // Non-admin blocked cleanly from preview and broadcast start
        $this->actingAs($this->staff)
            ->getJson(route('whatsapp.broadcast.preview', ['scope' => 'all']))
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->postJson(route('whatsapp.broadcast.start'), [
                'title' => 'Wishes',
                'scope' => 'all',
                'message_text' => 'Happy Wishes {patient_name}',
            ])
            ->assertForbidden();

        // Admin receives exact deduplication & invalid counts
        $this->actingAs($this->admin)
            ->getJson(route('whatsapp.broadcast.preview', ['scope' => 'all']))
            ->assertOk()
            ->assertJsonPath('total_matched', 3)
            ->assertJsonPath('unique_count', 1)
            ->assertJsonPath('duplicates_merged', 1)
            ->assertJsonPath('invalid_skipped', 1);
    }

    public function test_admin_can_send_paced_bulk_greetings_with_image_and_pause_resume_without_duplicates(): void
    {
        Storage::fake('local');

        Admission::create([
            'patient_name' => 'MRS. KAVITHA',
            'uhid' => 'UHID-GR1',
            'ip_no' => '2026/8901',
            'age' => '28',
            'sex' => 'Female',
            'contact' => '9876543210',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'diagnosis' => 'FTND',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        Admission::create([
            'patient_name' => 'MR. RAJA',
            'uhid' => 'UHID-GR2',
            'ip_no' => '2026/8902',
            'age' => '45',
            'sex' => 'Male',
            'contact' => '9443322110',
            'format' => 'general',
            'surgery_type' => 'medical',
            'diagnosis' => 'CHECKUP',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        // Duplicate mobile number merged cleanly
        Admission::create([
            'patient_name' => 'MRS. KAVITHA FAMILY',
            'uhid' => 'UHID-GR3',
            'ip_no' => '2026/8903',
            'age' => '30',
            'sex' => 'Female',
            'contact' => '09876543210',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'diagnosis' => 'FTND',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        $cardImage = UploadedFile::fake()->image('pongal_card.png', 200, 200);

        $startResp = $this->actingAs($this->admin)
            ->post(route('whatsapp.broadcast.start'), [
                'title' => 'Pongal Wishes',
                'scope' => 'all',
                'workflow' => 'all',
                'delay_ms' => 2500,
                'message_text' => 'Happy Pongal {patient_name}! Regards, Guru Hospital ({uhid})',
                'attachment' => $cardImage,
            ], ['Accept' => 'application/json']);

        $startResp->assertCreated()
            ->assertJsonPath('broadcast.status', 'running')
            ->assertJsonPath('broadcast.total_recipients', 2)
            ->assertJsonPath('broadcast.attachment_name', 'pongal_card.png');

        $broadcastId = (int) $startResp->json('broadcast.id');

        // Sequence: #1 succeeds, #2 sees bridge disconnect (pauses cleanly), then #2 succeeds after resume!
        Http::fake([
            'http://127.0.0.1:3100/send' => Http::sequence()
                ->push(['ok' => true, 'message_id' => 'WA_B1', 'jid' => '919443322110@s.whatsapp.net'], 200)
                ->push(['ok' => false, 'error' => 'Bridge disconnected temporarily'], 409)
                ->push(['ok' => true, 'message_id' => 'WA_B2', 'jid' => '919876543210@s.whatsapp.net'], 200),
        ]);

        // Tick 1: first unique recipient delivered
        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.next', ['broadcast' => $broadcastId]))
            ->assertOk()
            ->assertJsonPath('broadcast.sent_count', 1)
            ->assertJsonPath('broadcast.pending_count', 1)
            ->assertJsonPath('log.category', WhatsappMessageLog::CATEGORY_GREETING)
            ->assertJsonPath('log.attachment_name', 'pongal_card.png');

        // Non-admin still cannot advance campaign
        $this->actingAs($this->staff)
            ->postJson(route('whatsapp.broadcast.next', ['broadcast' => $broadcastId]))
            ->assertForbidden();

        // Tick 2 hits 409 disconnect -> pauses cleanly without failing recipient #2
        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.next', ['broadcast' => $broadcastId]))
            ->assertStatus(409)
            ->assertJsonPath('bridge_required', true)
            ->assertJsonPath('broadcast.status', 'paused')
            ->assertJsonPath('broadcast.failed_count', 0)
            ->assertJsonPath('broadcast.pending_count', 1);

        // Resume and dispatch remaining recipient #2
        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.resume', ['broadcast' => $broadcastId]))
            ->assertOk()
            ->assertJsonPath('broadcast.status', 'running');

        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.next', ['broadcast' => $broadcastId]))
            ->assertOk()
            ->assertJsonPath('done', true)
            ->assertJsonPath('broadcast.status', 'completed')
            ->assertJsonPath('broadcast.sent_count', 2)
            ->assertJsonPath('broadcast.failed_count', 0)
            ->assertJsonPath('broadcast.attachment_is_image', true)
            ->assertJsonPath('log.attachment_is_image', true);

        $this->assertDatabaseCount('whatsapp_message_logs', 2);
        // Single shared greeting card image is retained on private local disk for inline message previews
        $this->assertCount(1, Storage::disk('local')->allFiles('whatsapp_broadcasts'));

        $broadcastUrl = route('whatsapp.broadcasts.attachment', ['broadcast' => $broadcastId], false);
        $this->actingAs($this->admin)
            ->get($broadcastUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->staff)
            ->get($broadcastUrl)
            ->assertForbidden();

        $firstLog = WhatsappMessageLog::firstOrFail();
        $this->assertNotNull($firstLog->attachment_path);
        $this->actingAs($this->admin)
            ->get(route('whatsapp.logs.attachment', ['log' => $firstLog->id], false))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_admin_can_cancel_running_bulk_greeting_and_mark_remaining_skipped(): void
    {
        Admission::create([
            'patient_name' => 'MRS. DEVI',
            'uhid' => 'UHID-C1',
            'ip_no' => '2026/8951',
            'age' => '27',
            'sex' => 'Female',
            'contact' => '9876543210',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'diagnosis' => 'FTND',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        $start = $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.start'), [
                'title' => 'Cancelled Campaign',
                'scope' => 'all',
                'message_text' => 'Hello {patient_name}',
            ])
            ->assertCreated();

        $id = (int) $start->json('broadcast.id');

        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.cancel', ['broadcast' => $id]))
            ->assertOk()
            ->assertJsonPath('broadcast.status', 'cancelled')
            ->assertJsonPath('broadcast.skipped_count', 1);
    }

    public function test_staff_can_search_hospital_patients_and_view_only_hospital_dispatched_messages(): void
    {
        $adm1 = Admission::create([
            'patient_name' => 'MRS. KAVITHA DEVI',
            'uhid' => 'UHID-HP-1',
            'ip_no' => '2026/9101',
            'age' => '27',
            'sex' => 'Female',
            'contact' => '9876543210',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'diagnosis' => 'FTND',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->staff->id,
        ]);

        $adm2 = Admission::create([
            'patient_name' => 'MR. SUNDAR RAJ',
            'uhid' => 'UHID-HP-2',
            'ip_no' => '2026/9102',
            'age' => '52',
            'sex' => 'Male',
            'contact' => '9443322110',
            'format' => 'general',
            'surgery_type' => 'medical',
            'diagnosis' => 'DIABETES',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->staff->id,
        ]);

        WhatsappMessageLog::create([
            'user_id' => $this->staff->id,
            'admission_id' => $adm1->id,
            'patient_name' => $adm1->patient_name,
            'phone_raw' => '9876543210',
            'phone_normalized' => '919876543210',
            'category' => WhatsappMessageLog::CATEGORY_DISCHARGE,
            'message_text' => 'Discharge summary ready for Mrs. Kavitha Devi.',
            'source' => 'whatsapp_hub',
            'delivery_mode' => 'bridge',
            'status' => 'sent',
            'launched_at' => now(),
        ]);

        WhatsappMessageLog::create([
            'user_id' => $this->staff->id,
            'admission_id' => $adm2->id,
            'patient_name' => $adm2->patient_name,
            'phone_raw' => '9443322110',
            'phone_normalized' => '919443322110',
            'category' => WhatsappMessageLog::CATEGORY_CUSTOM,
            'message_text' => 'Follow up on Tuesday.',
            'source' => 'whatsapp_hub',
            'delivery_mode' => 'bridge',
            'status' => 'sent',
            'launched_at' => now(),
        ]);

        // Search finds only matching Hospital Patients + includes sent_count
        $this->actingAs($this->staff)
            ->getJson(route('whatsapp.patients', ['search' => 'KAVITHA']))
            ->assertOk()
            ->assertJsonCount(1, 'patients')
            ->assertJsonPath('patients.0.uhid', 'UHID-HP-1')
            ->assertJsonPath('patients.0.sent_count', 1);

        // Patient messages endpoint returns strictly that patient's hospital logs
        $this->actingAs($this->staff)
            ->getJson(route('whatsapp.patient_messages', ['admission_id' => $adm1->id]))
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.message_text', 'Discharge summary ready for Mrs. Kavitha Devi.');
    }

    public function test_admin_can_preview_and_send_custom_number_test_greeting_with_image(): void
    {
        Storage::fake('local');

        // Seed an unrelated real patient to confirm custom_numbers NEVER targets real patients
        Admission::create([
            'patient_name' => 'REAL PATIENT UNTOUCHED',
            'uhid' => 'UHID-REAL-01',
            'ip_no' => '2026/7701',
            'age' => '40',
            'sex' => 'Male',
            'contact' => '9000011111',
            'format' => 'general',
            'surgery_type' => 'medical',
            'diagnosis' => 'FEVER',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        $rawNumbers = "Admin Test: 9876543210\n+91 94433 22110 - Staff QA\n09876543210\n12345";

        // Non-admin blocked
        $this->actingAs($this->staff)
            ->postJson(route('whatsapp.broadcast.preview'), [
                'scope' => 'custom_numbers',
                'custom_numbers' => $rawNumbers,
            ])
            ->assertForbidden();

        // Admin preview parses labels, merges duplicate, skips invalid
        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.preview'), [
                'scope' => 'custom_numbers',
                'custom_numbers' => $rawNumbers,
            ])
            ->assertOk()
            ->assertJsonPath('total_matched', 4)
            ->assertJsonPath('unique_count', 2)
            ->assertJsonPath('duplicates_merged', 1)
            ->assertJsonPath('invalid_skipped', 1)
            ->assertJsonPath('sample.0.patient_name', 'Admin Test')
            ->assertJsonPath('sample.0.phone_normalized', '919876543210')
            ->assertJsonPath('sample.1.patient_name', 'Staff QA')
            ->assertJsonPath('sample.1.phone_normalized', '919443322110');

        // Empty / invalid numbers fail cleanly with 422
        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.start'), [
                'title' => 'Empty Test Group',
                'scope' => 'custom_numbers',
                'custom_numbers' => '12345',
                'message_text' => 'Happy Festival!',
            ])
            ->assertUnprocessable();

        $cardImage = UploadedFile::fake()->image('diwali_test_card.png', 200, 200);
        $startResp = $this->actingAs($this->admin)
            ->post(route('whatsapp.broadcast.start'), [
                'title' => 'Festival Test Run',
                'scope' => 'custom_numbers',
                'custom_numbers' => $rawNumbers,
                'delay_ms' => 2500,
                'message_text' => 'Happy Festival {patient_name}! Regards, Guru Hospital.',
                'attachment' => $cardImage,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('broadcast.scope', 'custom_numbers')
            ->assertJsonPath('broadcast.total_recipients', 2)
            ->assertJsonPath('broadcast.attachment_is_image', true);

        $broadcastId = (int) $startResp->json('broadcast.id');

        Http::fake([
            'http://127.0.0.1:3100/send' => Http::sequence()
                ->push(['ok' => true, 'message_id' => 'WA_T1', 'jid' => '919876543210@s.whatsapp.net'], 200)
                ->push(['ok' => true, 'message_id' => 'WA_T2', 'jid' => '919443322110@s.whatsapp.net'], 200),
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.next', ['broadcast' => $broadcastId]))
            ->assertOk()
            ->assertJsonPath('log.patient_name', 'Admin Test')
            ->assertJsonPath('log.admission_id', null)
            ->assertJsonPath('log.attachment_is_image', true);

        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.next', ['broadcast' => $broadcastId]))
            ->assertOk()
            ->assertJsonPath('done', true)
            ->assertJsonPath('broadcast.status', 'completed')
            ->assertJsonPath('broadcast.sent_count', 2)
            ->assertJsonPath('log.patient_name', 'Staff QA')
            ->assertJsonPath('log.admission_id', null);

        // Confirm real patient phone was NEVER sent anything
        $this->assertDatabaseMissing('whatsapp_message_logs', [
            'phone_normalized' => '919000011111',
        ]);
        $this->assertDatabaseCount('whatsapp_message_logs', 2);

        $firstLog = WhatsappMessageLog::firstOrFail();
        $this->actingAs($this->admin)
            ->get(route('whatsapp.logs.attachment', ['log' => $firstLog->id], false))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_admin_can_preview_and_send_grouped_clinical_and_other_staff_whatsapp_messages(): void
    {
        Admission::create([
            'patient_name' => 'Patient Untouched',
            'uhid' => 'UHID-STF-01',
            'ip_no' => '2026/9901',
            'contact' => '9000099999',
            'format' => 'general',
            'surgery_type' => 'medical',
            'diagnosis' => 'FEVER',
            'admission_at' => now(),
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        // Active clinical staff with duplicate phone across two role entries
        $doc = \App\Models\ClinicalStaff::create([
            'name' => 'DR. TEST UROLOGIST',
            'category' => 'consultant_doctor',
            'roles' => ['consultant_doctor'],
            'department' => 'UROLOGY',
            'phone' => '9445185540',
            'is_active' => true,
        ]);
        \App\Models\ClinicalStaff::create([
            'name' => 'DR. TEST UROLOGIST',
            'category' => 'surgeon',
            'roles' => ['surgeon'],
            'department' => 'UROLOGY',
            'phone' => '09445185540',
            'is_active' => true,
        ]);
        // Clinical staff without phone (skipped)
        \App\Models\ClinicalStaff::create([
            'name' => 'NO PHONE NURSE',
            'category' => 'staff_nurse',
            'roles' => ['staff_nurse'],
            'phone' => null,
            'is_active' => true,
        ]);
        // Inactive clinical staff (excluded)
        \App\Models\ClinicalStaff::create([
            'name' => 'INACTIVE DOCTOR',
            'category' => 'consultant_doctor',
            'roles' => ['consultant_doctor'],
            'phone' => '9111111111',
            'is_active' => false,
        ]);

        // Linked attendance row (belongs to clinical staff, not other staff)
        \App\Models\StaffAttendanceMember::create([
            'clinical_staff_id' => $doc->id,
            'name' => 'DR. TEST UROLOGIST',
            'role_label' => 'Consultant Doctor',
            'department' => 'UROLOGY',
            'phone' => '9445185540',
            'is_active' => true,
        ]);
        // Unlinked attendance row whose phone already belongs to clinical staff (excluded from other_staff)
        \App\Models\StaffAttendanceMember::create([
            'clinical_staff_id' => null,
            'name' => 'DR. TEST DUP',
            'role_label' => 'Admin',
            'department' => 'Administration',
            'phone' => '9445185540',
            'is_active' => true,
        ]);
        // Genuine Other Staff member
        \App\Models\StaffAttendanceMember::create([
            'clinical_staff_id' => null,
            'name' => 'RECEPTION RAMYA',
            'role_label' => 'Receptionist',
            'department' => 'Administration',
            'phone' => '9888877777',
            'is_active' => true,
        ]);

        // Clinical Staff group preview
        $this->actingAs($this->admin)
            ->getJson('/whatsapp/broadcast/preview?scope=clinical_staff')
            ->assertOk()
            ->assertJsonPath('unique_count', 1)
            ->assertJsonPath('duplicates_merged', 1)
            ->assertJsonPath('invalid_skipped', 1)
            ->assertJsonPath('sample.0.patient_name', 'DR. TEST UROLOGIST')
            ->assertJsonPath('sample.0.uhid', 'CLINICAL STAFF');

        // Other Staff group preview
        $this->actingAs($this->admin)
            ->getJson('/whatsapp/broadcast/preview?scope=other_staff')
            ->assertOk()
            ->assertJsonPath('unique_count', 1)
            ->assertJsonPath('sample.0.patient_name', 'RECEPTION RAMYA')
            ->assertJsonPath('sample.0.uhid', 'OTHER STAFF');

        // Combined All Staff group preview
        $this->actingAs($this->admin)
            ->getJson('/whatsapp/broadcast/preview?scope=all_staff')
            ->assertOk()
            ->assertJsonPath('unique_count', 2)
            ->assertJsonPath('duplicates_merged', 2);

        // Start & dispatch to Other Staff only
        $startResp = $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.start'), [
                'title' => 'Staff Shift Notice',
                'scope' => 'other_staff',
                'delay_ms' => 2500,
                'message_text' => 'Dear {patient_name}, please report at 8:30 AM.',
            ])
            ->assertCreated()
            ->assertJsonPath('broadcast.scope', 'other_staff')
            ->assertJsonPath('broadcast.total_recipients', 1);

        $broadcastId = (int) $startResp->json('broadcast.id');

        Http::fake([
            'http://127.0.0.1:3100/send' => Http::response(['ok' => true, 'message_id' => 'WA_STF1', 'jid' => '919888877777@s.whatsapp.net'], 200),
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.next', ['broadcast' => $broadcastId]))
            ->assertOk()
            ->assertJsonPath('done', true)
            ->assertJsonPath('log.patient_name', 'RECEPTION RAMYA')
            ->assertJsonPath('log.admission_id', null);

        $this->assertDatabaseMissing('whatsapp_message_logs', [
            'phone_normalized' => '919000099999',
        ]);
    }

    public function test_admin_can_list_whatsapp_groups_and_send_individual_messages_to_selected_members(): void
    {
        Http::fake([
            'http://127.0.0.1:3100/groups' => Http::response([
                'ok' => true,
                'status' => 'connected',
                'groups' => [
                    [
                        'id' => '120363000001@g.us',
                        'subject' => 'Hospital Doctors Group',
                        'size' => 5,
                        'is_community' => false,
                        'is_announce' => false,
                        'self_excluded' => 1,
                        'hidden_count' => 1,
                        'duplicates_merged' => 0,
                        'admin_count' => 1,
                        'resolvable_count' => 3,
                        'members' => [
                            ['id' => '919111100001@s.whatsapp.net', 'phone' => '919111100001', 'name' => 'Dr. Admin', 'is_admin' => true, 'role' => 'Admin'],
                            ['id' => '919111100002@s.whatsapp.net', 'phone' => '919111100002', 'name' => 'Dr. Priya', 'is_admin' => false, 'role' => 'Member'],
                            ['id' => '919111100003@s.whatsapp.net', 'phone' => '919111100003', 'name' => 'Nurse Kavya', 'is_admin' => false, 'role' => 'Member'],
                        ],
                    ],
                ],
            ], 200),
            'http://127.0.0.1:3100/send' => Http::response([
                'ok' => true,
                'message_id' => 'WA_GRP_01',
                'jid' => '919111100002@s.whatsapp.net',
            ], 200),
        ]);

        // Non-admin blocked from listing joined groups
        $this->actingAs($this->staff)
            ->getJson(route('whatsapp.bridge.groups'))
            ->assertForbidden();

        // Admin lists joined groups
        $this->actingAs($this->admin)
            ->getJson(route('whatsapp.bridge.groups'))
            ->assertOk()
            ->assertJsonPath('groups.0.id', '120363000001@g.us')
            ->assertJsonPath('groups.0.resolvable_count', 3)
            ->assertJsonPath('groups.0.hidden_count', 1);

        // Preview excluding admins and unchecking Nurse Kavya leaves only Dr. Priya
        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.preview'), [
                'scope' => 'whatsapp_group',
                'group_jid' => '120363000001@g.us',
                'exclude_admins' => true,
                'excluded_phones' => json_encode(['919111100003']),
            ])
            ->assertOk()
            ->assertJsonPath('unique_count', 1)
            ->assertJsonPath('hidden_count', 1)
            ->assertJsonPath('sample.0.patient_name', 'Dr. Priya')
            ->assertJsonPath('sample.0.phone_normalized', '919111100002');

        // Start & dispatch individual 1-to-1 message
        $startResp = $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.start'), [
                'title' => 'CME Reminder',
                'scope' => 'whatsapp_group',
                'group_jid' => '120363000001@g.us',
                'exclude_admins' => true,
                'excluded_phones' => json_encode(['919111100003']),
                'delay_ms' => 6000,
                'message_text' => 'Hi {patient_name}, CME meeting starts at 4 PM.',
            ])
            ->assertCreated()
            ->assertJsonPath('broadcast.scope', 'whatsapp_group')
            ->assertJsonPath('broadcast.filter_consultant', 'Hospital Doctors Group')
            ->assertJsonPath('broadcast.total_recipients', 1);

        $broadcastId = (int) $startResp->json('broadcast.id');

        $this->actingAs($this->admin)
            ->postJson(route('whatsapp.broadcast.next', ['broadcast' => $broadcastId]))
            ->assertOk()
            ->assertJsonPath('done', true)
            ->assertJsonPath('log.patient_name', 'Dr. Priya')
            ->assertJsonPath('log.phone_normalized', '919111100002');

        $this->assertDatabaseMissing('whatsapp_message_logs', [
            'phone_normalized' => '919111100001',
        ]);
        $this->assertDatabaseMissing('whatsapp_message_logs', [
            'phone_normalized' => '919111100003',
        ]);
    }
}
