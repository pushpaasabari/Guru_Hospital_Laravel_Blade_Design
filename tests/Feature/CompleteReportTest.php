<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Newborn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompleteReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Dr. Karthik MS',
            'email' => 'admin-complete@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.complete'))->assertRedirect(route('login'));
    }

    public function test_complete_report_computes_abstract_and_detailed_register_accurately(): void
    {
        $delivery = Admission::create([
            'patient_name' => 'MRS. KAVITHA',
            'uhid' => 'GH-C-01',
            'ip_no' => 'IP-C-01',
            'age' => '27',
            'sex' => 'Female',
            'admission_at' => '2026-12-05 09:00:00',
            'discharge_at' => '2026-12-08 11:00:00',
            'diagnosis' => 'G2P1L1 | TERM PREGNANCY',
            'consultant' => 'Dr. K. Ambika',
            'department' => 'OBG',
            'format' => 'cmchistn',
            'surgery_type' => 'delivery',
            'procedure_done' => 'LSCS',
            'payment_mode' => 'Insurance',
            'insurance_type' => 'CMCHISTN Govt Scheme',
            'mrd_incharge_name' => 'MRD Staff',
            'icd_code' => 'O80',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        Newborn::create([
            'admission_id' => $delivery->id,
            'sex' => 'Male',
            'birth_at' => '2026-12-05 14:20:00',
            'birth_weight_kg' => 3.10,
            'discharge_weight_kg' => 3.05,
            'apgar_1_min' => '8',
            'apgar_5_min' => '9',
            'birth_vaccines' => ['Vitamin K', 'BCG'],
            'vaccine_date' => '2026-12-06',
        ]);
        Newborn::create([
            'admission_id' => $delivery->id,
            'sex' => 'Female',
            'birth_at' => '2026-12-05 14:25:00',
            'birth_weight_kg' => 2.90,
            'apgar_1_min' => '8',
            'apgar_5_min' => '9',
        ]);

        Admission::create([
            'patient_name' => 'MR. SURESH',
            'uhid' => 'GH-C-02',
            'ip_no' => 'IP-C-02',
            'age' => '45',
            'sex' => 'Male',
            'admission_at' => '2026-12-06 10:00:00',
            'discharge_at' => null,
            'diagnosis' => 'RENAL CALCULUS',
            'consultant' => 'Dr. N. Jayaprakash',
            'department' => 'Urology',
            'format' => 'private',
            'surgery_type' => 'urology',
            'procedure_done' => 'URSL',
            'payment_mode' => 'Insurance',
            'status' => 'draft',
            'created_by' => $this->admin->id,
        ]);

        Admission::create([
            'patient_name' => 'MR. CANCELLED',
            'uhid' => 'GH-C-03',
            'ip_no' => 'IP-C-03',
            'age' => '38',
            'sex' => 'Male',
            'admission_at' => '2026-12-07 08:00:00',
            'discharge_at' => null,
            'diagnosis' => 'DENIED ADMISSION',
            'consultant' => 'Dr. N. Jayaprakash',
            'department' => 'General Surgery',
            'format' => 'cancelled',
            'surgery_type' => 'medical',
            'payment_mode' => 'Cash',
            'status' => 'draft',
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('reports.complete', [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
                'view' => 'both',
            ]))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/CompleteReport')
                ->where('metrics.total_cases', 3)
                ->where('metrics.discharged_count', 1)
                ->where('metrics.active_in_ward', 1)
                ->where('metrics.cancelled_count', 1)
                ->where('metrics.delivery_count', 1)
                ->where('metrics.urology_count', 1)
                ->where('metrics.surgical_count', 1)
                ->where('metrics.medical_count', 1)
                ->where('metrics.babies_total', 2)
                ->where('metrics.babies_male', 1)
                ->where('metrics.babies_female', 1)
                ->where('metrics.multiple_births_count', 1)
                ->where('metrics.avg_birth_weight_kg', 3)
                ->where('metrics.insurance_count', 2)
                ->where('metrics.cash_count', 1)
                ->where('metrics.mrd_signed_count', 1)
                ->where('metrics.icd_coded_count', 1)
                ->where('sectionCounts.active', 1)
                ->where('sectionCounts.cancelled', 1)
                ->has('abstract.procedures', 2)
                ->where('abstract.delivery_summary.total_deliveries', 1)
                ->where('abstract.delivery_summary.modes.lscs', 1)
                ->where('abstract.delivery_summary.twins_count', 1)
                ->where('abstract.delivery_summary.total_babies', 2)
                ->has('abstract.delivery_rows', 1)
                ->where('abstract.delivery_rows.0.category_label', 'G2')
                ->where('abstract.delivery_rows.0.delivery_mode_label', 'LSCS')
                ->has('abstract.birth_rows', 2)
                ->has('abstract.trends.chart_rows', 31)
                ->where('abstract.trends.peak.admissions', 1)
                ->has('records.data', 3)
                ->where('records.data.0.ip_no', 'IP-C-01')
                ->where('records.data.1.ip_no', 'IP-C-02')
                ->where('records.data.2.ip_no', 'IP-C-03')
                ->where('filters.sort_dir', 'asc')
            );

        // Descending sort_dir reverses Detailed Case Register order
        $this->actingAs($this->admin)
            ->get(route('reports.complete', [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
                'sort_dir' => 'desc',
            ]))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort_dir', 'desc')
                ->where('records.data.0.ip_no', 'IP-C-03')
                ->where('records.data.2.ip_no', 'IP-C-01')
            );

        // Slice filter returns only Cancelled cases in Detailed section while Abstract stays full cohort
        $this->actingAs($this->admin)
            ->get(route('reports.complete', [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
                'section' => 'cancelled',
            ]))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.total_cases', 3)
                ->has('records.data', 1)
                ->where('records.data.0.ip_no', 'IP-C-03')
            );
    }

    public function test_complete_report_csv_exports_abstract_and_detailed_sections(): void
    {
        $adm = Admission::create([
            'patient_name' => 'MRS. DEVI',
            'uhid' => 'GH-CSV-01',
            'ip_no' => 'IP-CSV-01',
            'admission_at' => '2026-12-10 09:00:00',
            'diagnosis' => 'PRIMI | TERM PREGNANCY',
            'procedure_done' => 'NORMAL DELIVERY',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'status' => 'draft',
            'created_by' => $this->admin->id,
        ]);
        Newborn::create([
            'admission_id' => $adm->id,
            'sex' => 'Female',
            'birth_at' => '2026-12-10 15:30:00',
            'birth_weight_kg' => 3.00,
            'apgar_1_min' => '8',
            'apgar_5_min' => '9',
            'birth_vaccines' => ['Vitamin K', 'OPV'],
            'vaccine_date' => '2026-12-10',
        ]);

        // Both mode
        $both = $this->actingAs($this->admin)->get(route('reports.complete', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'view' => 'both',
            'export' => 'csv',
        ]));
        $both->assertStatus(200);
        $content = $both->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('PART A: EXECUTIVE ABSTRACT', $content);
        $this->assertStringContainsString('PROCEDURE / SURGERY DONE SUMMARY', $content);
        $this->assertStringContainsString('DELIVERY & OBSTETRIC CATEGORY SUMMARY', $content);
        $this->assertStringContainsString('Delivery / Obstetric', $content);
        $this->assertStringContainsString('PART B: DETAILED CASE REGISTER', $content);
        $this->assertStringContainsString('PART C: DELIVERY REPORT', $content);
        $this->assertStringContainsString('PART D: BIRTH DETAILS REGISTER', $content);
        $this->assertStringContainsString('Vitamin K, OPV', $content);
        $this->assertStringContainsString('MRS. DEVI', $content);

        // Abstract only omits Part B
        $abstract = $this->actingAs($this->admin)->get(route('reports.complete', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'view' => 'abstract',
            'export' => 'csv',
        ]));
        $absContent = $abstract->streamedContent();
        $this->assertStringContainsString('PART A: EXECUTIVE ABSTRACT', $absContent);
        $this->assertStringNotContainsString('PART B: DETAILED CASE REGISTER', $absContent);

        // Detailed only omits Part A
        $detailed = $this->actingAs($this->admin)->get(route('reports.complete', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'view' => 'detailed',
            'export' => 'csv',
        ]));
        $detContent = $detailed->streamedContent();
        $this->assertStringNotContainsString('PART A: EXECUTIVE ABSTRACT', $detContent);
        $this->assertStringContainsString('PART B: DETAILED CASE REGISTER', $detContent);
    }

    public function test_complete_report_pdf_template_and_playwright_export_work(): void
    {
        $adm = Admission::create([
            'patient_name' => 'MR. TEST COMPLETE',
            'uhid' => 'GH-PDF-01',
            'ip_no' => 'IP-PDF-01',
            'admission_at' => '2026-12-12 10:00:00',
            'discharge_at' => '2026-12-14 12:00:00',
            'diagnosis' => 'HERNIA',
            'consultant' => 'Dr. N. Jayaprakash',
            'format' => 'general',
            'surgery_type' => 'other',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->get(route('reports.complete', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'view' => 'both',
            'export' => 'pdf',
        ]));
        $response->assertStatus(200);
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        // Rendered PDF Blade view includes embedded logo watermark; PNG mode omits fixed watermark
        $reportData = app(\App\Services\CompleteReportService::class)->build(collect([$adm]));
        $pdfHtml = view('pdf.complete-report-image', [
            'metrics' => $reportData['metrics'],
            'abstract' => $reportData['abstract'],
            'records' => collect([$adm]),
            'viewMode' => 'both',
            'section' => 'all',
            'filters' => [],
            'periodLabel' => '01.12.2026 to 31.12.2026',
            'isPdf' => true,
        ])->render();
        $this->assertStringContainsString('pdf-watermark', $pdfHtml);
        $this->assertStringContainsString('Admission Graph (Daily)', $pdfHtml);
        $this->assertStringContainsString('data:image/png;base64,', $pdfHtml);

        $pngHtml = view('pdf.complete-report-image', [
            'metrics' => $reportData['metrics'],
            'abstract' => $reportData['abstract'],
            'records' => collect([$adm]),
            'viewMode' => 'both',
            'section' => 'all',
            'filters' => [],
            'periodLabel' => '01.12.2026 to 31.12.2026',
            'isPdf' => false,
        ])->render();
        $this->assertStringNotContainsString('<div class="pdf-watermark"', $pngHtml);
    }

    public function test_complete_report_uses_birth_datetime_for_delivery_and_birth_sections(): void
    {
        // Mother admitted on Dec 31, baby born on Jan 1 at 01:15 AM
        $adm = Admission::create([
            'patient_name' => 'MRS. NEWYEAR MOTHER',
            'uhid' => 'GH-NY-01',
            'ip_no' => 'IP-NY-01',
            'admission_at' => '2026-12-31 22:00:00',
            'procedure_at' => null,
            'diagnosis' => 'PRIMI | TERM',
            'procedure_done' => 'NORMAL DELIVERY',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);
        Newborn::create([
            'admission_id' => $adm->id,
            'sex' => 'Female',
            'birth_at' => '2027-01-01 01:15:00',
            'birth_weight_kg' => 3.10,
        ]);

        // December Complete Report includes the admission cohort row, but 0 births/deliveries
        $this->actingAs($this->admin)
            ->get(route('reports.complete', [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.total_cases', 1)
                ->where('sectionCounts.delivery', 1)
                ->where('metrics.babies_total', 0)
                ->where('abstract.delivery_summary.total_deliveries', 0)
                ->has('abstract.delivery_rows', 0)
                ->has('abstract.birth_rows', 0)
            );

        // January Complete Report has 0 admissions, but 1 delivery and 1 birth (by birth_at)
        $this->actingAs($this->admin)
            ->get(route('reports.complete', [
                'date_from' => '2027-01-01',
                'date_to' => '2027-01-31',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.total_cases', 0)
                ->where('metrics.babies_total', 1)
                ->where('abstract.delivery_summary.total_deliveries', 1)
                ->has('abstract.delivery_rows', 1)
                ->where('abstract.delivery_rows.0.ip_no', 'IP-NY-01')
                ->has('abstract.birth_rows', 1)
                ->where('abstract.birth_rows.0.ip_no', 'IP-NY-01')
            );
    }
}
