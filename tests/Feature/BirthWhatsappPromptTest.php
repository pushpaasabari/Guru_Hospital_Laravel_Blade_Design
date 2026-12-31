<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\User;
use App\Models\WhatsappMessageLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BirthWhatsappPromptTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->doctor = User::create([
            'name' => 'Dr. K. Ambika',
            'email' => 'ambika-birth@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);
    }

    public function test_entering_birth_details_flashes_whatsapp_prompt_once_per_change(): void
    {
        $admission = Admission::create([
            'patient_name' => 'MRS. PRIYA',
            'uhid' => 'GH-BW-01',
            'ip_no' => 'IP-BW-01',
            'age' => '26',
            'sex' => 'Female',
            'contact' => '9876543210',
            'admission_at' => '2026-12-30 10:00:00',
            'diagnosis' => 'PRIMI | TERM',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'status' => 'draft',
            'created_by' => $this->doctor->id,
        ]);

        // 1. Entering newborn details flashes birth_whatsapp_prompt
        $first = $this->actingAs($this->doctor)->put(route('admissions.surgery.update', $admission), [
            'procedure_done' => 'EMERGENCY LSCS',
            'next_step' => 'stay',
            'newborns' => [
                [
                    'sex' => 'Female',
                    'birth_at' => '2026-12-31T08:10',
                    'birth_weight_kg' => 3.10,
                ],
            ],
        ]);
        $first->assertRedirect(route('admissions.surgery', $admission));
        $first->assertSessionHas('birth_whatsapp_prompt');
        $prompt = session('birth_whatsapp_prompt');
        $this->assertSame('MRS. PRIYA', $prompt['admission']['patient_name']);
        $this->assertSame('9876543210', $prompt['admission']['contact']);
        $this->assertCount(1, $prompt['newborns']);
        $this->assertSame('Female', $prompt['newborns'][0]['sex']);

        // 2. Re-saving unchanged birth details does NOT re-flash the popup
        $second = $this->actingAs($this->doctor)->put(route('admissions.surgery.update', $admission), [
            'procedure_done' => 'EMERGENCY LSCS',
            'post_operative_diagnosis' => 'Live female baby delivered',
            'next_step' => 'stay',
            'newborns' => [
                [
                    'sex' => 'Female',
                    'birth_at' => '2026-12-31T08:10',
                    'birth_weight_kg' => 3.10,
                ],
            ],
        ]);
        $second->assertRedirect(route('admissions.surgery', $admission));
        $second->assertSessionMissing('birth_whatsapp_prompt');

        // 3. Adding a second baby (Twins) re-flashes prompt and carries through to Stage 5 redirect
        $third = $this->actingAs($this->doctor)->put(route('admissions.surgery.update', $admission), [
            'procedure_done' => 'EMERGENCY LSCS',
            'next_step' => 'discharge',
            'newborns' => [
                [
                    'sex' => 'Female',
                    'birth_at' => '2026-12-31T08:10',
                    'birth_weight_kg' => 3.10,
                ],
                [
                    'sex' => 'Male',
                    'birth_at' => '2026-12-31T08:14',
                    'birth_weight_kg' => 2.85,
                ],
            ],
        ]);
        $third->assertRedirect(route('admissions.discharge', $admission));
        $third->assertSessionHas('birth_whatsapp_prompt');
        $this->assertCount(2, session('birth_whatsapp_prompt')['newborns']);
    }

    public function test_non_delivery_surgery_save_does_not_flash_birth_prompt(): void
    {
        $admission = Admission::create([
            'patient_name' => 'MR. KUMAR',
            'uhid' => 'GH-BW-02',
            'ip_no' => 'IP-BW-02',
            'age' => '44',
            'sex' => 'Male',
            'contact' => '9876543211',
            'admission_at' => '2026-12-30 10:00:00',
            'diagnosis' => 'INGUINAL HERNIA',
            'format' => 'general',
            'surgery_type' => 'other',
            'status' => 'draft',
            'created_by' => $this->doctor->id,
        ]);

        $response = $this->actingAs($this->doctor)->put(route('admissions.surgery.update', $admission), [
            'procedure_done' => 'HERNIOPLASTY',
            'next_step' => 'stay',
        ]);
        $response->assertRedirect(route('admissions.surgery', $admission));
        $response->assertSessionMissing('birth_whatsapp_prompt');
    }

    public function test_birth_whatsapp_modal_sends_message_via_in_app_bridge(): void
    {
        Http::fake([
            'http://127.0.0.1:3100/send' => Http::response([
                'ok' => true,
                'message_id' => 'wa-birth-123',
                'jid' => '919876543210@s.whatsapp.net',
            ], 200),
        ]);

        $admission = Admission::create([
            'patient_name' => 'MRS. PRIYA',
            'uhid' => 'GH-BW-03',
            'ip_no' => 'IP-BW-03',
            'contact' => '9876543210',
            'admission_at' => '2026-12-30 10:00:00',
            'diagnosis' => 'PRIMI',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'status' => 'draft',
            'created_by' => $this->doctor->id,
        ]);

        $res = $this->actingAs($this->doctor)->postJson(route('whatsapp.send'), [
            'phone' => '919876543210',
            'message_text' => '*BIRTH INTIMATION — GURU HOSPITAL* Baby Girl 3.10 kg',
            'category' => 'custom',
            'admission_id' => $admission->id,
            'patient_name' => $admission->patient_name,
            'source' => 'birth_modal',
        ]);

        $res->assertStatus(201)->assertJson(['ok' => true]);
        $this->assertDatabaseHas(WhatsappMessageLog::class, [
            'admission_id' => $admission->id,
            'source' => 'birth_modal',
            'phone_normalized' => '919876543210',
            'status' => 'sent',
        ]);
    }
}
