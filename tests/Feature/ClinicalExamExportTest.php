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
}
