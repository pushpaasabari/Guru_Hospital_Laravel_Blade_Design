<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\User;
use App\Models\WhatsappMessageLog;
use App\Services\DocumentPackPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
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
            ->assertJsonPath('ok', true);

        $this->actingAs($this->staff)
            ->getJson(route('whatsapp.bridge.messages', ['phone' => '9876543210']))
            ->assertOk()
            ->assertJsonPath('ok', true);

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

        // 3. Custom safe file upload & blocked executable extension
        $pdfFile = UploadedFile::fake()->create('lab_report.pdf', 12, 'application/pdf');
        $this->actingAs($this->staff)
            ->post(route('whatsapp.send'), [
                'phone' => '9876543210',
                'message_text' => 'Attached lab report.',
                'category' => 'custom',
                'attachment' => $pdfFile,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('log.attachment_name', 'lab_report.pdf');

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
}
