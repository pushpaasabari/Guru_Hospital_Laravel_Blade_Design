<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\User;
use App\Support\AdmissionInputNormalizer;
use App\Support\CsvSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InputSanitizationAndValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $nurse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin-san@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'administrator',
            'is_active' => true,
        ]);

        $this->nurse = User::create([
            'name' => 'Nurse User',
            'email' => 'nurse-san@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'nursing_staff',
            'is_active' => true,
        ]);
    }

    public function test_csv_sanitizer_neutralizes_whitespace_and_newline_prefixed_formulas(): void
    {
        $this->assertSame("' =SUM(A1)", CsvSanitizer::cell(' =SUM(A1)'));
        $this->assertSame("'\n=1+1", CsvSanitizer::cell("\n=1+1"));
        $this->assertSame("'-12.5\n", CsvSanitizer::cell("-12.5\n"));
        $this->assertSame('-12.5', CsvSanitizer::cell('-12.5'));
        $this->assertSame('Normal Text', CsvSanitizer::cell('Normal Text'));
    }

    public function test_admission_normalizer_strips_control_chars_without_corrupting_math_comparisons(): void
    {
        $dirty = "Hb < 10.5\x00\u{200B}\nWBC > 4000\x07";
        $this->assertSame("Hb < 10.5\nWBC > 4000", AdmissionInputNormalizer::stripControlChars($dirty, true));
        $this->assertSame('Hb < 10.5 WBC > 4000', AdmissionInputNormalizer::stripControlChars($dirty, false));
    }

    public function test_store_admission_rejects_array_investigations_excess_blood_loss_and_bad_relation(): void
    {
        $this->actingAs($this->nurse)
            ->post('/admissions', [
                'patient_name' => 'Test Patient',
                'uhid' => 'UHID-VAL-01',
                'ip_no' => 'IP-VAL-01',
                'admission_at' => '2026-12-27 10:00:00',
                'format' => 'digital_summary',
                'surgery_type' => Admission::WORKFLOW_MEDICAL,
                'diagnosis' => 'Fever',
                'investigations' => ['bad' => 'array'],
                'blood_loss_ml' => 50000,
                'payment_mode' => 'Insurance',
                'insurance_type' => 'Private Insurance / TPA',
                'insurance_company' => 'Star Health',
                'policy_number' => 'POL-123',
                'policy_holder_relation' => 'InvalidRelation',
            ])
            ->assertSessionHasErrors(['investigations', 'blood_loss_ml', 'policy_holder_relation']);
    }

    public function test_update_discharge_enforces_discharge_after_stored_admission_date(): void
    {
        $admission = Admission::create([
            'patient_name' => 'Date Check Patient',
            'uhid' => 'UHID-DATE-01',
            'ip_no' => 'IP-DATE-01',
            'diagnosis' => 'Test',
            'admission_at' => '2026-12-27 12:00:00',
            'surgery_type' => Admission::WORKFLOW_MEDICAL,
            'status' => 'draft',
            'created_by' => $this->nurse->id,
        ]);

        $this->actingAs($this->nurse)
            ->put(route('admissions.discharge.update', $admission), [
                'discharge_at' => '2026-12-26 09:00:00',
                'next_step' => 'stay',
            ])
            ->assertSessionHasErrors(['discharge_at']);
    }

    public function test_whatsapp_broadcast_validates_workflow_and_date_order(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/whatsapp/broadcast/preview', [
                'scope' => 'all_patients',
                'workflow' => 'not_a_real_workflow',
                'from_date' => '2026-12-27',
                'to_date' => '2026-12-20',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['workflow', 'to_date']);
    }

    public function test_anesthesia_type_rejects_negative_sort_order(): void
    {
        $this->actingAs($this->admin)
            ->post('/anesthesia-types', [
                'name' => 'Test Invalid Sort',
                'sort_order' => -5,
            ])
            ->assertSessionHasErrors(['sort_order']);
    }

    public function test_document_approval_validates_notes_length_and_sanitizes_control_chars(): void
    {
        $admission = Admission::create([
            'patient_name' => 'Approval Check',
            'uhid' => 'UHID-APP-01',
            'ip_no' => 'IP-APP-01',
            'diagnosis' => 'Test',
            'admission_at' => '2026-12-27 12:00:00',
            'surgery_type' => Admission::WORKFLOW_MEDICAL,
            'status' => 'draft',
            'created_by' => $this->nurse->id,
        ]);

        $this->actingAs($this->nurse)
            ->post(route('documents.submit-review', $admission), [
                'notes' => str_repeat('a', 2005),
            ])
            ->assertSessionHasErrors(['notes']);

        $this->actingAs($this->nurse)
            ->post(route('documents.submit-review', $admission), [
                'notes' => "Ready for review\x00\x07\nPlease check",
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('document_approvals', [
            'admission_id' => $admission->id,
            'notes_or_correction_reason' => "Ready for review\nPlease check",
        ]);
    }
}
