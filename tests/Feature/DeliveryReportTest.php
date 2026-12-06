<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Newborn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DeliveryReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_delivery_report(): void
    {
        $this->get('/reports/delivery')->assertRedirect('/login');
    }

    public function test_delivery_report_categorizes_primi_g2_g3_g4_g5_and_mtp_accurately(): void
    {
        $doctor = User::create([
            'name' => 'Dr. K. Ambika Jayaprakash',
            'email' => 'ambika@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        // 1. Primi - Emergency LSCS
        $primi = $this->createCase($doctor->id, [
            'patient_name' => 'MRS. PRIMI PATIENT',
            'uhid' => 'GH-DL-01',
            'ip_no' => '2026/5101',
            'diagnosis' => 'PRIMI | EDD 30.11.2026 | OLIGOHYDRAMNIOS WITH CPD',
            'procedure_done' => 'Emergency LSCS',
            'surgery_type' => 'delivery',
        ]);
        Newborn::create(['admission_id' => $primi->id, 'sex' => 'Male', 'birth_weight_kg' => '3.10']);

        // 2. G2 - Normal Vaginal Delivery
        $g2 = $this->createCase($doctor->id, [
            'patient_name' => 'MRS. G2 PATIENT',
            'uhid' => 'GH-DL-02',
            'ip_no' => '2026/5102',
            'diagnosis' => 'G2P1L1 | AT TERM | IN LABOUR',
            'procedure_done' => 'Labour Natural with Episiotomy (FTND)',
            'surgery_type' => 'delivery',
        ]);
        Newborn::create(['admission_id' => $g2->id, 'sex' => 'Female', 'birth_weight_kg' => '2.95']);

        // 3. G3 - Elective Repeat LSCS
        $g3 = $this->createCase($doctor->id, [
            'patient_name' => 'MRS. G3 PATIENT',
            'uhid' => 'GH-DL-03',
            'ip_no' => '2026/5103',
            'diagnosis' => 'G3P1L1A1 | PREVIOUS LSCS | AT TERM',
            'procedure_done' => 'Elective Repeat LSCS with Pfannenstiel Incision',
            'surgery_type' => 'delivery',
        ]);
        Newborn::create(['admission_id' => $g3->id, 'sex' => 'Male', 'birth_weight_kg' => '3.25']);

        // 4. G4 - Normal Delivery (spaced G4 syntax in HPI)
        $g4 = $this->createCase($doctor->id, [
            'patient_name' => 'MRS. G4 PATIENT',
            'uhid' => 'GH-DL-04',
            'ip_no' => '2026/5104',
            'diagnosis' => 'TERM PREGNANCY WITH ANAEMIA',
            'clinical_history' => 'G4 P2 L2 A1 | ADMITTED FOR SAFE CONFINEMENT',
            'procedure_done' => 'FTND',
            'surgery_type' => 'delivery',
        ]);
        Newborn::create(['admission_id' => $g4->id, 'sex' => 'Female', 'birth_weight_kg' => '2.80']);

        // 5. G5 - LSCS + Sterilisation
        $g5 = $this->createCase($doctor->id, [
            'patient_name' => 'MRS. G5 PATIENT',
            'uhid' => 'GH-DL-05',
            'ip_no' => '2026/5105',
            'diagnosis' => 'G5P3L3A1 | TERM GESTATION',
            'procedure_done' => 'Emergency LSCS with Bilateral Tubal Sterilisation',
            'surgery_type' => 'delivery',
        ]);
        Newborn::create(['admission_id' => $g5->id, 'sex' => 'Male', 'birth_weight_kg' => '3.40']);

        // 6. MTP (logged under 'other' surgical workflow with G3 obstetric history)
        $this->createCase($doctor->id, [
            'patient_name' => 'MRS. MTP PATIENT',
            'uhid' => 'GH-DL-06',
            'ip_no' => '2026/5106',
            'diagnosis' => 'G3P2L2 | REQUESTED FOR MTP',
            'procedure_done' => 'MVA followed by Laparoscopic Bilateral Tubal Ligation',
            'icd_code' => 'O04.9 / Z30.2',
            'surgery_type' => 'other',
        ]);

        // 7. Twin delivery with 2 newborns (G2 + Twins + LSCS)
        $twinsDelivery = $this->createCase($doctor->id, [
            'patient_name' => 'MRS. G2 TWINS PATIENT',
            'uhid' => 'GH-DL-07',
            'ip_no' => '2026/5107',
            'diagnosis' => 'G2P1L1 | DCDA TWINS | AT TERM',
            'procedure_done' => 'Emergency LSCS for Twin Delivery',
            'icd_code' => 'O84.2',
            'surgery_type' => 'delivery',
        ]);
        Newborn::create(['admission_id' => $twinsDelivery->id, 'sex' => 'Male', 'birth_weight_kg' => '2.40']);
        Newborn::create(['admission_id' => $twinsDelivery->id, 'sex' => 'Female', 'birth_weight_kg' => '2.35']);

        // 8. Twin gestation identified by clinical diagnosis even before newborns added
        $this->createCase($doctor->id, [
            'patient_name' => 'MRS. PRIMI TWINS NOTE',
            'uhid' => 'GH-DL-08',
            'ip_no' => '2026/5108',
            'diagnosis' => 'PRIMI | MCDA TWINS',
            'procedure_done' => 'Emergency LSCS',
            'surgery_type' => 'other',
        ]);

        // Non-obstetric medical case containing "MG2" must NOT appear
        $this->createCase($doctor->id, [
            'patient_name' => 'MR. NON OBSTETRIC',
            'uhid' => 'GH-MD-01',
            'ip_no' => '2026/5198',
            'sex' => 'Male',
            'diagnosis' => 'ACUTE GASTRITIS | TAB. MG2',
            'procedure_done' => 'Conservative Management',
            'surgery_type' => 'medical',
        ]);

        // Superseded record must NOT appear
        $this->createCase($doctor->id, [
            'patient_name' => 'MRS. SUPERSEDED PRIMI',
            'uhid' => 'GH-DL-99',
            'ip_no' => '2026/5199',
            'diagnosis' => 'PRIMI',
            'surgery_type' => 'delivery',
            'status' => 'superseded',
        ]);

        $this->actingAs($doctor)
            ->get(route('reports.delivery'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/DeliveryReport')
                ->where('metrics.total_cases', 8)
                ->where('metrics.primi_count', 2)
                ->where('metrics.g2_count', 2)
                ->where('metrics.g3_count', 1)
                ->where('metrics.g4_count', 1)
                ->where('metrics.g5_count', 1)
                ->where('metrics.mtp_count', 1)
                ->where('metrics.twins_count', 2)
                ->where('twinsSummary.total', 2)
                ->where('twinsSummary.babies_count', 2)
                ->where('metrics.lscs_count', 5)
                ->where('metrics.normal_count', 2)
                ->where('metrics.sterilisation_count', 2)
                ->where('metrics.total_babies', 7)
                ->where('metrics.male_babies', 4)
                ->where('metrics.female_babies', 3)
                ->has('rows', 8)
            );

        // Filter by category = mtp
        $this->actingAs($doctor)
            ->get(route('reports.delivery', ['category' => 'mtp']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('rows', 1)
                ->where('rows.0.patient_name', 'MRS. MTP PATIENT')
                ->where('rows.0.category', 'mtp')
                ->where('rows.0.gravida_label', 'G3')
                ->where('rows.0.is_mtp', true)
            );

        // Filter by category = twins
        $this->actingAs($doctor)
            ->get(route('reports.delivery', ['category' => 'twins']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('rows', 2)
                ->where('rows.0.is_twins', true)
                ->where('rows.1.is_twins', true)
            );

        // Filter by category = primi (includes both Primi singleton and Primi Twins)
        $this->actingAs($doctor)
            ->get(route('reports.delivery', ['category' => 'primi']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('rows', 2)
            );

        // Filter by delivery_mode = normal (returns G2 + G4 only)
        $this->actingAs($doctor)
            ->get(route('reports.delivery', ['delivery_mode' => 'normal']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.total_cases', 2)
                ->where('metrics.g2_count', 1)
                ->where('metrics.g4_count', 1)
                ->where('metrics.twins_count', 0)
                ->has('rows', 2)
            );
    }

    public function test_delivery_report_exports_csv_pdf_and_image(): void
    {
        $doctor = User::create([
            'name' => 'Dr. Delivery Export',
            'email' => 'delivery-export@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        $primi = $this->createCase($doctor->id, [
            'patient_name' => 'EXPORT PRIMI CASE',
            'uhid' => 'GH-DEX-01',
            'ip_no' => '2026/5201',
            'diagnosis' => 'PRIMI | AT TERM',
            'procedure_done' => 'Emergency LSCS',
            'surgery_type' => 'delivery',
        ]);
        Newborn::create(['admission_id' => $primi->id, 'sex' => 'Girl', 'birth_weight_kg' => '3.05']);

        $this->createCase($doctor->id, [
            'patient_name' => 'EXPORT MTP CASE',
            'uhid' => 'GH-DEX-02',
            'ip_no' => '2026/5202',
            'diagnosis' => 'G2P1L1 | FOR MTP',
            'procedure_done' => 'MVA for MTP',
            'icd_code' => 'O04.9',
            'surgery_type' => 'delivery',
        ]);

        // CSV Export
        $csvResp = $this->actingAs($doctor)->get(route('reports.delivery', ['export' => 'csv']));
        $csvResp->assertOk();
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('Category (Primi/G2-G5/MTP)', $csv);
        $this->assertStringContainsString('Is Twins', $csv);
        $this->assertStringContainsString('EXPORT PRIMI CASE', $csv);
        $this->assertStringContainsString('EXPORT MTP CASE', $csv);
        $this->assertStringContainsString('Primi', $csv);
        $this->assertStringContainsString('MTP', $csv);

        // Playwright A4 Landscape PDF Export
        $pdfResp = $this->actingAs($doctor)->get(route('reports.delivery', ['export' => 'pdf']));
        $pdfResp->assertOk();
        $this->assertEquals('application/pdf', (string) $pdfResp->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());

        // Playwright High-Res PNG Image Export
        $imgResp = $this->actingAs($doctor)->get(route('reports.delivery', ['export' => 'image']));
        $imgResp->assertOk();
        $this->assertEquals('image/png', (string) $imgResp->headers->get('content-type'));
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", (string) $imgResp->getContent());
    }

    public function test_delivery_report_month_wise_breakdown_filtering_and_month_csv(): void
    {
        $doctor = User::create([
            'name' => 'Dr. Monthly Delivery',
            'email' => 'delivery-monthly@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        // November 2026: 1 Primi + 1 MTP
        $novPrimi = $this->createCase($doctor->id, [
            'patient_name' => 'NOV PRIMI CASE',
            'uhid' => 'GH-DM-01',
            'ip_no' => '2026/5301',
            'admission_at' => '2026-11-14 09:00:00',
            'diagnosis' => 'PRIMI | AT TERM',
            'procedure_done' => 'Emergency LSCS',
        ]);
        Newborn::create(['admission_id' => $novPrimi->id, 'sex' => 'Male', 'birth_weight_kg' => '3.15']);

        $this->createCase($doctor->id, [
            'patient_name' => 'NOV MTP CASE',
            'uhid' => 'GH-DM-02',
            'ip_no' => '2026/5302',
            'admission_at' => '2026-11-22 10:00:00',
            'diagnosis' => 'G2P1L1 | FOR MTP',
            'procedure_done' => 'MVA for MTP',
            'icd_code' => 'O04.9',
            'surgery_type' => 'other',
        ]);

        // December 2026: 1 G3 Twins
        $decTwins = $this->createCase($doctor->id, [
            'patient_name' => 'DEC G3 TWINS',
            'uhid' => 'GH-DM-03',
            'ip_no' => '2026/5303',
            'admission_at' => '2026-12-02 07:30:00',
            'diagnosis' => 'G3P2L2 | DCDA TWINS',
            'procedure_done' => 'Elective Repeat LSCS for Twin Delivery',
            'icd_code' => 'O84.2',
        ]);
        Newborn::create(['admission_id' => $decTwins->id, 'sex' => 'Male', 'birth_weight_kg' => '2.45']);
        Newborn::create(['admission_id' => $decTwins->id, 'sex' => 'Female', 'birth_weight_kg' => '2.30']);

        // Default view scopes to current calendar month when no explicit filters are provided
        $nowTz = now(config('app.timezone') ?: 'Asia/Kolkata');
        $this->actingAs($doctor)
            ->get(route('reports.delivery'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.year', (string) $nowTz->format('Y'))
                ->where('filters.month', $nowTz->format('Y-m'))
                ->where('metrics.total_cases', 1)
                ->has('rows', 1)
                ->where('rows.0.patient_name', 'DEC G3 TWINS')
            );

        // Explicit all-years / all-months view aggregates active months cleanly
        $this->actingAs($doctor)
            ->get(route('reports.delivery', ['year' => 'all', 'month' => 'all']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('monthlyBreakdown', 2)
                ->where('monthlyBreakdown.0.month_key', '2026-11')
                ->where('monthlyBreakdown.0.total_cases', 2)
                ->where('monthlyBreakdown.0.primi_count', 1)
                ->where('monthlyBreakdown.0.mtp_count', 1)
                ->where('monthlyBreakdown.1.month_key', '2026-12')
                ->where('monthlyBreakdown.1.total_cases', 1)
                ->where('monthlyBreakdown.1.g3_count', 1)
                ->where('monthlyBreakdown.1.twins_count', 1)
                ->where('monthlyBreakdown.1.babies_count', 2)
            );

        // Year 2026 + Month 12 filters cards/rows to December while preserving all 12 calendar months in table
        $this->actingAs($doctor)
            ->get(route('reports.delivery', ['year' => '2026', 'month' => '12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.year', '2026')
                ->where('filters.month', '2026-12')
                ->where('metrics.total_cases', 1)
                ->where('metrics.g3_count', 1)
                ->where('metrics.twins_count', 1)
                ->has('rows', 1)
                ->where('rows.0.patient_name', 'DEC G3 TWINS')
                ->has('monthlyBreakdown', 12)
                ->where('monthlyBreakdown.10.month_key', '2026-11')
                ->where('monthlyBreakdown.10.total_cases', 2)
                ->where('monthlyBreakdown.11.month_key', '2026-12')
                ->where('monthlyBreakdown.11.total_cases', 1)
            );

        // Month-Wise CSV export
        $monthCsvResp = $this->actingAs($doctor)->get(route('reports.delivery', [
            'year' => '2026',
            'export' => 'month_csv',
        ]));
        $monthCsvResp->assertOk();
        $monthCsv = $monthCsvResp->streamedContent();
        $this->assertStringContainsString('Month,"Total Cases",Primi,G2,G3,G4,G5,MTP,Twins', $monthCsv);
        $this->assertStringContainsString('"November 2026",2,1,0,0,0,0,1,0', $monthCsv);
        $this->assertStringContainsString('"December 2026",1,0,0,1,0,0,0,1', $monthCsv);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createCase(int $userId, array $overrides = []): Admission
    {
        return Admission::create(array_merge([
            'patient_name' => 'TEST OBG PATIENT',
            'uhid' => 'GH-OBG-00',
            'ip_no' => '2026/5000',
            'age' => '26',
            'sex' => 'Female',
            'admission_at' => '2026-12-01 08:30:00',
            'procedure_at' => '2026-12-01 12:00:00',
            'discharge_at' => '2026-12-04 11:00:00',
            'consultant' => 'DR. K. AMBIKA JAYAPRAKASH',
            'surgeon' => 'DR. K. AMBIKA JAYAPRAKASH',
            'department' => 'Obstetrics & Gynaecology',
            'diagnosis' => 'PRIMI',
            'procedure_done' => 'Emergency LSCS',
            'format' => 'general',
            'surgery_type' => 'delivery',
            'status' => 'approved',
            'created_by' => $userId,
        ], $overrides));
    }
}
