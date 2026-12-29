<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\User;
use App\Services\DischargeSummaryFormatter;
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

    public function test_stage_1_update_preserves_multiline_investigations_medications_and_orders(): void
    {
        $admission = Admission::create([
            'patient_name' => 'MULTILINE PATIENT',
            'uhid' => 'UHID-ML-01',
            'ip_no' => 'IP-ML-01',
            'sex' => 'Female',
            'diagnosis' => 'DELIVERY CASE',
            'admission_at' => '2026-12-27 10:00:00',
            'format' => Admission::FORMAT_GENERAL,
            'surgery_type' => Admission::WORKFLOW_DELIVERY,
            'status' => 'draft',
            'created_by' => $this->nurse->id,
        ]);

        $investigations = "Hb : 13.8\nBG : A POSITIVE\nRBS : 67.2\nUREA : 19.7\nCREATININE : 0.54\nURIC ACID : 5.26";
        $medications = "* Tab. Cefixime 200mg (1-0-1) x 7 Days - After food\n* Cap. Cyra-D (1-0-0) x 5 Days - Before food";
        $postopOrders = "1. NPO for 6 hours\n2. IV Fluids: RL @ 100 ml/hr\n3. Inj - Pan 40mg IV BD";

        $this->actingAs($this->nurse)
            ->put(route('admissions.update', $admission), [
                'patient_name' => 'MULTILINE PATIENT',
                'uhid' => 'UHID-ML-01',
                'ip_no' => 'IP-ML-01',
                'sex' => 'Female',
                'admission_at' => '2026-12-27 10:00:00',
                'format' => Admission::FORMAT_GENERAL,
                'surgery_type' => Admission::WORKFLOW_DELIVERY,
                'diagnosis' => "G2P1L1\nAT TERM",
                'clinical_history' => "COMPLAINTS LINE 1\nHPI LINE 2",
                'examination' => "O/E: NO PALLOR\nP/A: TERM UTERUS",
                'investigations' => $investigations,
                'medication_orders' => $medications,
                'postoperative_orders' => $postopOrders,
                'procedure_note' => "Step 1\nStep 2",
                'findings' => "Finding 1\nFinding 2",
                'discharge_advice' => "Advice 1\nAdvice 2",
                'newborns' => [
                    [
                        'sex' => 'Female',
                        'neonatal_care' => "Line 1\nLine 2",
                        'notes' => "Note 1\nNote 2",
                    ],
                ],
                'next_step' => 'stay',
            ])
            ->assertRedirect(route('admissions.edit', $admission));

        $admission->refresh()->load('newborns');

        $this->assertSame($investigations, $admission->investigations);
        $this->assertSame($medications, $admission->medication_orders);
        $this->assertSame($postopOrders, $admission->postoperative_orders);
        $this->assertSame("COMPLAINTS LINE 1\nHPI LINE 2", $admission->clinical_history);
        $this->assertSame("O/E: NO PALLOR\nP/A: TERM UTERUS", $admission->examination);
        $this->assertSame("Step 1\nStep 2", $admission->procedure_note);
        $this->assertSame("Finding 1\nFinding 2", $admission->findings);
        $this->assertSame("Advice 1\nAdvice 2", $admission->discharge_advice);
        $this->assertSame("Line 1\nLine 2", $admission->newborns->first()->neonatal_care);
        $this->assertSame("Note 1\nNote 2", $admission->newborns->first()->notes);
    }

    public function test_discharge_summary_formatter_recovers_flattened_investigations_medications_and_postop_orders(): void
    {
        $flattenedInv = 'Hb : 13.8 BG : A POSITIVE RBS : 67.2 Blood Urea : 19.7 Serum Creatinine : 0.54 URIC ACID : 5.26 ECG : NSR';
        $formattedInv = DischargeSummaryFormatter::formatInvestigations($flattenedInv);
        $invMap = collect($formattedInv)->pluck('value', 'label')->all();

        $this->assertSame('13.8', $invMap['HB'] ?? null);
        $this->assertSame('A POSITIVE', $invMap['BLOOD GROUP'] ?? null);
        $this->assertSame('67.2', $invMap['RBS'] ?? null);
        $this->assertSame('19.7', $invMap['UREA'] ?? null);
        $this->assertSame('0.54', $invMap['CREATININE'] ?? null);
        $this->assertSame('5.26', $invMap['URIC ACID'] ?? null);
        $this->assertSame('NSR', $invMap['ECG'] ?? null);

        $flattenedMeds = '* Tab. Cefixime 200mg (1-0-1) x 7 Days - After food * Cap. Cyra-D (1-0-0) x 5 Days - Before food * Tab. Lasix 40mg (1-0-0) x 5 Days - After food';
        $formattedMeds = DischargeSummaryFormatter::formatMedications($flattenedMeds);
        $this->assertCount(3, $formattedMeds);
        $this->assertSame('Tab. Cefixime 200mg', $formattedMeds[0]['medicine']);
        $this->assertSame('Cap. Cyra-D', $formattedMeds[1]['medicine']);
        $this->assertSame('Tab. Lasix 40mg', $formattedMeds[2]['medicine']);

        $surgicalDrugs = DischargeSummaryFormatter::formatSurgicalDrugs("* Tab. Atarax 10mg (0-0-1) 5 nos\n* Tab. Cefixime 200mg (1-0-1) 10 nos");
        $this->assertCount(2, $surgicalDrugs);
        $this->assertSame('Tab. Atarax 10mg', $surgicalDrugs[0]['drug']);
        $this->assertSame('Tab. Cefixime 200mg', $surgicalDrugs[1]['drug']);

        $flattenedOrders = '1. NPO for 6 hours 2. IV Fluids: RL @ 100 ml/hr 3. Inj - Pan 40mg IV BD';
        $formattedOrders = DischargeSummaryFormatter::formatPostoperativeOrders($flattenedOrders);
        $this->assertCount(3, $formattedOrders);
        $this->assertSame('NPO for 6 hours', $formattedOrders[0]['order']);
        $this->assertSame('IV Fluids: RL @ 100 ml/hr', $formattedOrders[1]['order']);
        $this->assertSame('Inj - Pan 40mg IV BD', $formattedOrders[2]['order']);
    }
}
