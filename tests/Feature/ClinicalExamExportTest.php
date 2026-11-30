<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClinicalExamExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Dr. Ambika',
            'email' => 'ambika@guruhospital.local',
            'password' => bcrypt('password'),
            'role' => 'doctor',
            'department' => 'Obstetrics & Gynaecology',
            'doctor_reg_no' => 'TNMC-45920',
            'is_active' => true,
        ]);
    }

    private function createAdmission(array $overrides = []): Admission
    {
        return Admission::create(array_merge([
            'created_by' => $this->user->id,
            'patient_name' => 'KAVITHA',
            'uhid' => 'GH2026/' . rand(100, 999),
            'ip_no' => 'IP/2026/' . rand(100, 999),
            'age' => '29',
            'sex' => 'Female',
            'admission_at' => now(),
            'department' => 'Obstetrics & Gynaecology',
            'consultant' => 'Dr. Ambika',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'diagnosis' => 'Primigravida at term',
            'status' => 'draft',
        ], $overrides));
    }

    public function test_guest_cannot_access_clinical_exam_export(): void
    {
        $this->get('/admissions/export/clinical-exam?export=csv')->assertRedirect('/login');
        $this->get('/admissions/export/clinical-exam?export=json')->assertRedirect('/login');
    }

    public function test_authenticated_user_can_export_clinical_exam_csv(): void
    {
        $this->createAdmission([
            'patient_name' => 'MRS. ANITHA',
            'uhid' => 'GH/101',
            'ip_no' => 'IP/101',
            'clinical_history' => 'G2P1L1 at 38 weeks',
            'examination' => "O/E: Conscious, afebrile, no pallor\nCVS & RS: NAD\nP/A: Uterus term size, FHS good",
        ]);

        $this->createAdmission([
            'patient_name' => 'MR. RAMESH',
            'uhid' => 'GH/102',
            'ip_no' => 'IP/102',
            'sex' => 'Male',
            'surgery_type' => 'other',
            'department' => 'Urology',
            'examination' => null,
        ]);

        $response = $this->actingAs($this->user)->get('/admissions/export/clinical-exam?export=csv');

        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('clinical_examination_2_2_all_', (string) $response->headers->get('Content-Disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('2.2 Clinical & Systemic Examination', $csv);
        $this->assertStringContainsString('MRS. ANITHA', $csv);
        $this->assertStringContainsString('MR. RAMESH', $csv);
        $this->assertStringContainsString('O/E: CONSCIOUS, AFEBRILE, NO PALLOR', $csv);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admission.clinical_exam_exported',
            'auditable_type' => 'Admission',
        ]);
    }

    public function test_authenticated_user_can_export_clinical_exam_json_with_phrase_analytics_and_filters(): void
    {
        $this->createAdmission([
            'patient_name' => 'PATIENT ONE',
            'uhid' => 'GH/201',
            'ip_no' => 'IP/201',
            'surgery_type' => 'delivery',
            'department' => 'Obstetrics & Gynaecology',
            'examination' => "O/E: Conscious, afebrile\nCVS & RS: NAD\nP/A: Uterus term size, relaxed | FHS good & regular",
        ]);

        $this->createAdmission([
            'patient_name' => 'PATIENT TWO',
            'uhid' => 'GH/202',
            'ip_no' => 'IP/202',
            'surgery_type' => 'delivery',
            'department' => 'Obstetrics & Gynaecology',
            'examination' => "O/E: Conscious, no pallor\nCVS & RS: NAD",
        ]);

        $this->createAdmission([
            'patient_name' => 'PATIENT EMPTY',
            'uhid' => 'GH/203',
            'ip_no' => 'IP/203',
            'surgery_type' => 'medical',
            'department' => 'General Medicine',
            'examination' => '   ',
        ]);

        // Unfiltered JSON export returns all 3 records + aggregated phrase analytics
        $fullResponse = $this->actingAs($this->user)->get('/admissions/export/clinical-exam?export=json');
        $fullResponse->assertStatus(200);
        $this->assertStringContainsString('clinical_examination_2_2_all_', (string) $fullResponse->headers->get('Content-Disposition'));

        $payload = json_decode((string) $fullResponse->getContent(), true);
        $this->assertIsArray($payload);
        $this->assertSame(3, $payload['summary']['total_records']);
        $this->assertSame(2, $payload['summary']['with_examination_count']);
        $this->assertSame(1, $payload['summary']['without_examination_count']);

        $topLines = collect($payload['summary']['top_examination_lines']);
        $nadLine = $topLines->firstWhere('line', 'CVS & RS: NAD');
        $this->assertNotNull($nadLine);
        $this->assertSame(2, $nadLine['count']);

        $topPhrases = collect($payload['summary']['top_examination_phrases']);
        $consciousPhrase = $topPhrases->firstWhere('phrase', 'CONSCIOUS');
        $this->assertNotNull($consciousPhrase);
        $this->assertSame(2, $consciousPhrase['count']);

        // only_filled=1 + surgery_type=delivery excludes empty records
        $filteredResponse = $this->actingAs($this->user)->get('/admissions/export/clinical-exam?export=json&only_filled=1&surgery_type=delivery&search=PATIENT%20ONE');
        $filteredResponse->assertStatus(200);
        $this->assertStringContainsString('clinical_examination_2_2_filled_only_', (string) $filteredResponse->headers->get('Content-Disposition'));

        $filteredPayload = json_decode((string) $filteredResponse->getContent(), true);
        $this->assertSame(1, $filteredPayload['summary']['total_records']);
        $this->assertSame('PATIENT ONE', $filteredPayload['records'][0]['patient_name']);
        $this->assertSame('delivery', $filteredPayload['filters']['surgery_type']);

        $this->assertGreaterThanOrEqual(2, AuditLog::where('action', 'admission.clinical_exam_exported')->count());
    }

    public function test_administration_downloads_hub_enforces_access_and_reports_metrics(): void
    {
        $this->createAdmission([
            'patient_name' => 'MRS. DOWNLOAD ONE',
            'uhid' => 'GH/301',
            'ip_no' => 'IP/301',
            'clinical_history' => 'G2P1L1 at term',
            'examination' => 'CVS: NAD, RS: CLEAR',
            'procedure_name' => 'Emergency LSCS',
            'procedure_done' => 'Emergency LSCS with SPT incision',
            'procedure_note' => 'Under SA abdomen opened in layers.',
            'incision' => 'Pfannenstiel',
            'findings' => 'Alive male baby, clear liquor',
            'status' => 'generated',
        ]);

        $this->createAdmission([
            'patient_name' => 'MR. DOWNLOAD TWO',
            'uhid' => 'GH/302',
            'ip_no' => 'IP/302',
            'sex' => 'Male',
            'examination' => null,
            'clinical_history' => null,
            'procedure_name' => null,
            'procedure_done' => null,
            'procedure_note' => null,
            'findings' => null,
            'status' => 'draft',
        ]);

        // Guests redirect to login; regular clinical roles cannot open Administration Downloads
        $this->get(route('downloads.index'))->assertRedirect(route('login'));
        $this->actingAs($this->user)->get(route('downloads.index'))->assertForbidden();

        $admin = User::create([
            'name' => 'Hospital Admin',
            'email' => 'admin.dl@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'administrator',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('downloads.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Downloads/Index')
                ->where('stats.total_admissions', 2)
                ->where('stats.filled_2_2_exams', 1)
                ->where('stats.filled_2_1_history', 1)
                ->where('stats.filled_4_3_operative', 1)
                ->where('stats.filled_procedures', 1)
                ->where('stats.generated_count', 1)
                ->has('consultants', 1)
            );
    }

    public function test_guest_cannot_access_operative_notes_export(): void
    {
        $this->get('/admissions/export/operative-notes?export=csv')->assertRedirect('/login');
        $this->get('/admissions/export/operative-notes?export=json')->assertRedirect('/login');
    }

    public function test_authenticated_user_can_export_operative_notes_csv_with_procedure_fields(): void
    {
        $this->createAdmission([
            'patient_name' => 'MRS. LAKSHMI',
            'uhid' => 'GH/401',
            'ip_no' => 'IP/401',
            'surgery_type' => 'delivery',
            'procedure_name' => 'Emergency Lower Segment Caesarean Section',
            'procedure_done' => 'Emergency LSCS with Bilateral Tubal Ligation',
            'procedure_note' => "Under SA, abdomen opened in layers.\nAlive baby delivered safely.",
            'incision' => 'Pfannenstiel incision',
            'findings' => 'Clear liquor, intact placenta',
            'blood_loss_ml' => 350,
            'complications' => 'Nil',
            'specimen' => 'Placenta for HPE',
            'drain' => 'Nil',
        ]);

        $this->createAdmission([
            'patient_name' => 'MR. SURESH',
            'uhid' => 'GH/402',
            'ip_no' => 'IP/402',
            'sex' => 'Male',
            'surgery_type' => 'medical',
            'department' => 'General Medicine',
            'procedure_name' => null,
            'procedure_done' => null,
            'procedure_note' => null,
            'incision' => null,
            'findings' => null,
        ]);

        $response = $this->actingAs($this->user)->get('/admissions/export/operative-notes?export=csv');

        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('operative_narrative_4_3_all_', (string) $response->headers->get('Content-Disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Procedure / Surgery Name', $csv);
        $this->assertStringContainsString('Procedure Done / Operation Summary', $csv);
        $this->assertStringContainsString('4.3 Detailed Operative Procedure Note', $csv);
        $this->assertStringContainsString('MRS. LAKSHMI', $csv);
        $this->assertStringContainsString('Emergency Lower Segment Caesarean Section', $csv);
        $this->assertStringContainsString('Emergency LSCS with Bilateral Tubal Ligation', $csv);
        $this->assertStringContainsString('Pfannenstiel incision', $csv);
        $this->assertStringContainsString('Clear liquor, intact placenta', $csv);
        $this->assertStringContainsString('MR. SURESH', $csv);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admission.operative_notes_exported',
            'auditable_type' => 'Admission',
        ]);
    }

    public function test_authenticated_user_can_export_operative_notes_json_with_analytics_and_only_filled_filter(): void
    {
        $this->createAdmission([
            'patient_name' => 'OP PATIENT ONE',
            'uhid' => 'GH/501',
            'ip_no' => 'IP/501',
            'surgery_type' => 'other',
            'department' => 'Urology',
            'procedure_name' => 'Left URSL + DJ Stenting',
            'procedure_done' => 'Left Ureteroscopic Lithotripsy',
            'procedure_note' => "Under SA, left ureteric calculus fragmented with holmium laser.\n4.5Fr DJ stent placed.",
            'incision' => 'Natural orifice (Transurethral)',
            'findings' => 'Left VUJ calculus 8mm, mild mucosal edema',
            'blood_loss_ml' => 20,
            'complications' => 'Nil',
        ]);

        $this->createAdmission([
            'patient_name' => 'OP PATIENT TWO',
            'uhid' => 'GH/502',
            'ip_no' => 'IP/502',
            'surgery_type' => 'other',
            'department' => 'Urology',
            'procedure_name' => 'Right RIRS + DJ Stenting',
            'procedure_done' => 'Right RIRS',
            'procedure_note' => null,
            'incision' => null,
            'findings' => 'Right lower pole renal calculus',
        ]);

        $this->createAdmission([
            'patient_name' => 'OP PATIENT EMPTY',
            'uhid' => 'GH/503',
            'ip_no' => 'IP/503',
            'surgery_type' => 'medical',
            'department' => 'General Medicine',
            'procedure_name' => null,
            'procedure_done' => null,
            'procedure_note' => '   ',
            'incision' => '',
            'findings' => null,
        ]);

        // Unfiltered JSON export includes all 3 records + analytics
        $fullResponse = $this->actingAs($this->user)->get('/admissions/export/operative-notes?export=json');
        $fullResponse->assertStatus(200);
        $this->assertStringContainsString('operative_narrative_4_3_all_', (string) $fullResponse->headers->get('Content-Disposition'));

        $payload = json_decode((string) $fullResponse->getContent(), true);
        $this->assertIsArray($payload);
        $this->assertSame(3, $payload['summary']['total_records']);
        $this->assertSame(1, $payload['summary']['with_operative_note_count']);
        $this->assertSame(2, $payload['summary']['with_findings_count']);
        $this->assertSame(2, $payload['summary']['with_4_3_section_count']);
        $this->assertSame(1, $payload['summary']['without_4_3_section_count']);
        $this->assertSame(2, $payload['summary']['with_procedure_name_count']);
        $this->assertSame(2, $payload['summary']['with_procedure_done_count']);

        // only_filled=1 + surgery_type=other + search excludes empty and non-matching records
        $filteredResponse = $this->actingAs($this->user)->get('/admissions/export/operative-notes?export=json&only_filled=1&surgery_type=other&search=OP%20PATIENT%20ONE');
        $filteredResponse->assertStatus(200);
        $this->assertStringContainsString('operative_narrative_4_3_filled_only_', (string) $filteredResponse->headers->get('Content-Disposition'));

        $filteredPayload = json_decode((string) $filteredResponse->getContent(), true);
        $this->assertSame(1, $filteredPayload['summary']['total_records']);
        $this->assertSame('OP PATIENT ONE', $filteredPayload['records'][0]['patient_name']);
        $this->assertSame('Left URSL + DJ Stenting', $filteredPayload['records'][0]['procedure_name']);
        $this->assertSame('Left Ureteroscopic Lithotripsy', $filteredPayload['records'][0]['procedure_done']);
        $this->assertSame('Natural orifice (Transurethral)', $filteredPayload['records'][0]['incision']);
        $this->assertSame('Left VUJ calculus 8mm, mild mucosal edema', $filteredPayload['records'][0]['findings']);
        $this->assertTrue($filteredPayload['records'][0]['has_4_3_operative_narrative']);
    }
}
