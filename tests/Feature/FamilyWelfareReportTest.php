<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Newborn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FamilyWelfareReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Dr. Karthik MS',
            'email' => 'fw-admin@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.family-welfare'))->assertRedirect(route('login'));
    }

    public function test_auto_populates_deliveries_births_sterilisation_iucd_and_mtp_for_selected_month(): void
    {
        // 1. Admitted Dec 31, delivered Jan 1 02:30 AM (Night Emergency CS + PPS + Male LBW baby)
        $csAdm = Admission::create([
            'patient_name' => 'MRS. KAVITHA',
            'uhid' => 'GH-FW-01',
            'ip_no' => 'IP-FW-01',
            'age' => '28',
            'sex' => 'Female',
            'address_line1' => 'KODAIKANAL VILLAGE',
            'admission_at' => '2026-12-31 23:00:00',
            'procedure_at' => '2027-01-01 02:30:00',
            'diagnosis' => 'G2P1L1 (1M 0F) TERM PREGNANCY',
            'procedure_done' => 'EMERGENCY LSCS WITH TUBECTOMY (PPS)',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);
        Newborn::create([
            'admission_id' => $csAdm->id,
            'sex' => 'Male',
            'birth_at' => '2027-01-01 02:35:00',
            'birth_weight_kg' => 2.20,
        ]);

        // 2. Normal delivery on Jan 10 with Female baby + PPIUCD 380-A
        $ndAdm = Admission::create([
            'patient_name' => 'MRS. PRIYA',
            'uhid' => 'GH-FW-02',
            'ip_no' => 'IP-FW-02',
            'age' => '22',
            'sex' => 'Female',
            'address_line1' => 'DHARMAPURI TOWN',
            'admission_at' => '2027-01-10 08:00:00',
            'procedure_at' => '2027-01-10 11:00:00',
            'diagnosis' => 'PRIMI TERM PREGNANCY',
            'procedure_done' => 'LABOUR NATURAL WITH PPIUCD 380-A',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);
        Newborn::create([
            'admission_id' => $ndAdm->id,
            'sex' => 'Female',
            'birth_at' => '2027-01-10 11:10:00',
            'birth_weight_kg' => 3.10,
        ]);

        // 3. MTP on Jan 15 (MMA, 8 weeks, 26 yrs, rural)
        Admission::create([
            'patient_name' => 'MRS. MEENA',
            'uhid' => 'GH-FW-03',
            'ip_no' => 'IP-FW-03',
            'age' => '26',
            'sex' => 'Female',
            'address_line1' => 'O G HALLI',
            'admission_at' => '2027-01-15 09:00:00',
            'procedure_at' => '2027-01-15 10:00:00',
            'diagnosis' => 'MTP 8 WEEKS G2P1L1',
            'procedure_done' => 'MEDICAL TERMINATION OF PREGNANCY (MMA)',
            'format' => 'general',
            'surgery_type' => 'other',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        // 4. Cancelled admission in Jan should NOT be counted
        Admission::create([
            'patient_name' => 'MRS. CANCELLED',
            'uhid' => 'GH-FW-04',
            'ip_no' => 'IP-FW-04',
            'age' => '25',
            'sex' => 'Female',
            'admission_at' => '2027-01-20 09:00:00',
            'diagnosis' => 'MTP DENIED',
            'format' => 'cancelled',
            'surgery_type' => 'other',
            'status' => 'draft',
            'created_by' => $this->admin->id,
        ]);

        // January 2027 picks up all 3 active events (including mother admitted Dec 31!)
        $res = $this->actingAs($this->admin)
            ->get(route('reports.family-welfare', ['month' => '2027-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/FamilyWelfareReport')
                ->where('report.month', '2027-01')
                ->where('report.month_label', 'January 2027')
                ->where('report.auto_summary.deliveries', 2)
                ->where('report.auto_summary.live_births', 2)
                ->where('report.auto_summary.lbw', 1)
                ->where('report.auto_summary.lscs_night', 1)
                ->where('report.auto_summary.sterilisation', 1)
                ->where('report.auto_summary.iucd', 1)
                ->where('report.auto_summary.mtp', 1)
            );

        $vals = $res->viewData('page')['props']['report']['values'];
        $expected = [
            'female_ster.a.rural' => 1,
            'iucd_insertion.c.c380a' => 1,
            'ppiucd_breakup.b.c380a' => 1,
            'del_mode.b.male' => 1,
            'del_mode.a.female' => 1,
            'del_age.c.male' => 1,
            'del_age.b.female' => 1,
            'del_order.b.male' => 1,
            'del_order.a.female' => 1,
            'birth_details.b.male' => 1,
            'birth_details.c.male' => 1,
            'birth_details.b.female' => 1,
            'birth_details.e.male' => 1,
            'mtp_total.a.rural' => 1,
            'mtp_tech.a.rural' => 1,
            'mma_kit.a.rural' => 1,
            'mtp_duration.a_i.rural' => 1,
            'mtp_age.d.rural' => 1,
            'mtp_contra.g.rural' => 1,
            'demo_age.25_29.tub' => 1,
            'demo_living.1_0.tub' => 1,
            'demo_age.20_24.ppiucd' => 1,
            'demo_living.0.ppiucd' => 1,
            'cov_del.0_1.total_deliveries' => 1,
            'cov_del.2.total_deliveries' => 1,
            'cov_del.2.sterilisation' => 1,
            'cov_del.0_1.ppiucd' => 1,
            'cov_ab.1.mtp_total' => 1,
        ];
        foreach ($expected as $k => $v) {
            $this->assertSame($v, $vals[$k] ?? null, "Mismatch for {$k}");
        }

        // December 2026 must NOT count the Jan 1 birth/delivery or procedure
        $this->actingAs($this->admin)
            ->get(route('reports.family-welfare', ['month' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.auto_summary.deliveries', 0)
                ->where('report.auto_summary.sterilisation', 0)
            );
    }

    public function test_saves_and_resets_manual_monthly_overrides_and_omits_upto_the_month(): void
    {
        $this->actingAs($this->admin)
            ->put(route('reports.family-welfare.save'), [
                'month' => '2027-01',
                'institution_name' => 'GURU HOSPITAL, DHARMAPURI',
                'remarks' => 'Verified monthly FW register.',
                'overrides' => [
                    'nirodh.a.rural' => 25,
                    'nirodh.a.urban' => 15,
                    'antara_im.a.urban' => 4,
                    'chhaya.a.rural' => 6,
                    'invalid.fake.key' => 999,
                ],
            ])
            ->assertRedirect(route('reports.family-welfare', ['month' => '2027-01']));

        $savedRes = $this->actingAs($this->admin)
            ->get(route('reports.family-welfare', ['month' => '2027-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.overrides_count', 4)
                ->where('report.remarks', 'Verified monthly FW register.')
            );
        $savedVals = $savedRes->viewData('page')['props']['report']['values'];
        $this->assertSame(25, $savedVals['nirodh.a.rural']);
        $this->assertSame(15, $savedVals['nirodh.a.urban']);
        $this->assertSame(4, $savedVals['antara_im.a.urban']);
        $this->assertSame(6, $savedVals['chhaya.a.rural']);
        $this->assertArrayNotHasKey('invalid.fake.key', $savedVals);

        // CSV includes During the Month data and NO Upto the Month columns
        $csvRes = $this->actingAs($this->admin)
            ->get(route('reports.family-welfare', ['month' => '2027-01', 'export' => 'csv']));
        $csvRes->assertOk();
        $csv = $csvRes->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('During the Month ONLY', $csv);
        $this->assertStringContainsString('"Total Condoms Distributed in Institution",25,15,40', $csv);
        $this->assertStringNotContainsString('Upto the Month', $csv);
        $this->assertStringNotContainsString('UPTO THE MONTH', $csv);

        // PDF Blade renders strictly During the Month and excludes Upto the Month
        $report = app(\App\Services\FamilyWelfareMonthlyReportService::class)->build('2027-01');
        $html = view('pdf.family-welfare-report', [
            'report' => $report,
            'logoDataUri' => null,
            'isPdf' => true,
        ])->render();
        $this->assertStringContainsString('INSTITUTIONAL MONTHLY PROGRESS REPORT ON FAMILY WELFARE PROGRAMME', $html);
        $this->assertStringContainsString('COVERAGE OF DELIVERED MOTHERS (DURING THE MONTH)', $html);
        $this->assertStringContainsString('COVERAGE OF ABORTIONS (MTP+OTHER THAN MTP) (DURING THE MONTH)', $html);
        $this->assertStringContainsString('Verified monthly FW register.', $html);
        $this->assertStringNotContainsString('Upto the Month', $html);
        $this->assertStringNotContainsString('UPTO THE MONTH', $html);

        // Real Playwright PDF export returns valid PDF binary
        $pdfRes = $this->actingAs($this->admin)
            ->get(route('reports.family-welfare', ['month' => '2027-01', 'export' => 'pdf']));
        $pdfRes->assertOk();
        $this->assertSame('application/pdf', $pdfRes->headers->get('Content-Type'));
        $pdfBytes = $pdfRes->getContent();
        $this->assertStringStartsWith('%PDF-', $pdfBytes);

        // Count actual PDF pages to ensure clean 6-page layout
        $pageCount = preg_match_all('/\/Type\s*\/Page\b(?!s)/', $pdfBytes);
        $this->assertSame(6, $pageCount, "Expected exactly 6 pages in generated PDF, got {$pageCount}.");

        // Reset to auto clears overrides
        $this->actingAs($this->admin)
            ->put(route('reports.family-welfare.save'), [
                'month' => '2027-01',
                'reset_to_auto' => true,
            ])
            ->assertRedirect(route('reports.family-welfare', ['month' => '2027-01']));

        $resetRes = $this->actingAs($this->admin)
            ->get(route('reports.family-welfare', ['month' => '2027-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.overrides_count', 0)
            );
        $this->assertSame(0, $resetRes->viewData('page')['props']['report']['values']['nirodh.a.rural']);
    }
}
