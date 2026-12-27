<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardMonthlySummaryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guest_is_redirected_from_dashboard_summary_endpoint(): void
    {
        $this->get('/dashboard/summary')->assertRedirect('/login');
    }

    public function test_dashboard_cards_and_summary_api_scope_counts_to_selected_calendar_month(): void
    {
        $doctor = User::create([
            'name' => 'Dr. Census Lead',
            'email' => 'census@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        // 1. November draft that stays incomplete
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', 'Asia/Kolkata'));
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'NOV DRAFT PATIENT',
            'uhid' => 'GH-9101',
            'ip_no' => '2026/9101',
            'admission_at' => '2026-11-18 10:00:00',
            'status' => 'draft',
        ]));

        // 2. November admission submitted for doctor review later in December
        Carbon::setTestNow(Carbon::parse('2026-11-25 11:00:00', 'Asia/Kolkata'));
        $novSubmittedInDec = Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'NOV ADMITTED DEC REVIEW',
            'uhid' => 'GH-9102',
            'ip_no' => '2026/9102',
            'admission_at' => '2026-11-25 11:00:00',
            'status' => 'draft',
        ]));

        // 3. November admission already awaiting review, approved later in December
        Carbon::setTestNow(Carbon::parse('2026-11-26 12:00:00', 'Asia/Kolkata'));
        $novApprovedInDec = Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'NOV ADMITTED DEC APPROVED',
            'uhid' => 'GH-9103',
            'ip_no' => '2026/9103',
            'admission_at' => '2026-11-26 12:00:00',
            'status' => 'ready_for_review',
            'submitted_for_review_at' => '2026-11-27 09:00:00',
        ]));

        // 4. November generated admission touched/updated in December (approved_at stays Nov)
        Carbon::setTestNow(Carbon::parse('2026-11-28 09:00:00', 'Asia/Kolkata'));
        $novGeneratedReprintedInDec = Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'NOV GENERATED REPRINTED',
            'uhid' => 'GH-9104',
            'ip_no' => '2026/9104',
            'admission_at' => '2026-11-28 09:00:00',
            'approved_at' => '2026-11-29 17:00:00',
            'status' => 'generated',
        ]));

        // 5. IST month-boundary admission (Dec 1 01:00 IST = Nov 30 19:30 UTC)
        Carbon::setTestNow(Carbon::parse('2026-12-01 01:00:00', 'Asia/Kolkata'));
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'DEC IST BOUNDARY DRAFT',
            'uhid' => 'GH-9201',
            'ip_no' => '2026/9201',
            'admission_at' => '2026-12-01 01:00:00',
            'status' => 'draft',
        ]));

        // Status transitions occurring in December on November admissions + reprint metadata edit
        Carbon::setTestNow(Carbon::parse('2026-12-05 15:00:00', 'Asia/Kolkata'));
        $this->actingAs($doctor)
            ->post(route('documents.submit-review', $novSubmittedInDec))
            ->assertRedirect();

        $this->actingAs($doctor)
            ->post(route('documents.approve', $novApprovedInDec))
            ->assertRedirect();

        $novGeneratedReprintedInDec->update([
            'discharge_at' => '2026-11-30 10:00:00',
        ]);

        // 6-8. December admissions across review_pending, approved, and generated states
        Carbon::setTestNow(Carbon::parse('2026-12-10 14:00:00', 'Asia/Kolkata'));
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'DEC REVIEW PENDING',
            'uhid' => 'GH-9202',
            'ip_no' => '2026/9202',
            'admission_at' => '2026-12-04 10:00:00',
            'submitted_for_review_at' => '2026-12-04 16:00:00',
            'status' => 'ready_for_review',
        ]));

        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'DEC APPROVED PACK',
            'uhid' => 'GH-9203',
            'ip_no' => '2026/9203',
            'admission_at' => '2026-12-06 09:00:00',
            'approved_at' => '2026-12-07 12:00:00',
            'status' => 'approved',
        ]));

        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'DEC GENERATED PACK',
            'uhid' => 'GH-9204',
            'ip_no' => '2026/9204',
            'admission_at' => '2026-12-08 11:00:00',
            'approved_at' => '2026-12-09 18:00:00',
            'status' => 'generated',
        ]));

        $this->assertSame('2026-12-05 15:00:00', $novSubmittedInDec->fresh()->submitted_for_review_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-05 15:00:00', $novApprovedInDec->fresh()->approved_at?->format('Y-m-d H:i:s'));

        // Dashboard page scopes both monthlySummary AND Inpatient Admissions Directory to current month (Dec 2026)
        $this->actingAs($doctor)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('counts.total', 4)
                ->has('admissions.data', 4)
                ->where('filters.date_from', '2026-12-01')
                ->where('filters.date_to', '2026-12-31')
                ->where('filters.all_dates', false)
                ->where('monthlySummary.totalPatients', 4)
                ->where('monthlySummary.reviewPending', 2)
                ->where('monthlySummary.approvedReady', 3)
                ->where('monthlySummary.draftsInactive', 1)
                ->where('monthlySummary.month', 'December 2026')
                ->where('monthlySummary.shortMonth', 'Dec 2026')
                ->where('monthlySummary.monthKey', '2026-12')
                ->where('monthlySummary.currentMonthKey', '2026-12')
                ->where('monthlySummary.isCurrentMonth', true)
                ->where('monthlySummary.timezone', 'Asia/Kolkata')
            );

        // Explicit all_dates=1 mode loads all historical admissions in Directory
        $this->actingAs($doctor)
            ->get(route('dashboard', ['all_dates' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.total', 8)
                ->has('admissions.data', 8)
                ->where('filters.all_dates', true)
            );

        // Selecting a prior month via ?month=2026-11 scopes Directory to November 2026 cleanly
        $this->actingAs($doctor)
            ->get(route('dashboard', ['month' => '2026-11']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.total', 4)
                ->has('admissions.data', 4)
                ->where('filters.date_from', '2026-11-01')
                ->where('filters.date_to', '2026-11-30')
            );

        // API endpoint: default current month (December 2026)
        $this->actingAs($doctor)
            ->getJson(route('dashboard.summary'))
            ->assertOk()
            ->assertJson([
                'totalPatients' => 4,
                'reviewPending' => 2,
                'approvedReady' => 3,
                'draftsInactive' => 1,
                'month' => 'December 2026',
                'shortMonth' => 'Dec 2026',
                'monthKey' => '2026-12',
                'currentMonthKey' => '2026-12',
                'isCurrentMonth' => true,
                'startOfMonth' => '2026-12-01 00:00:00',
                'endOfMonth' => '2026-12-31 23:59:59',
                'timezone' => 'Asia/Kolkata',
            ])
            ->assertJsonPath('availableMonths.0.key', '2026-12')
            ->assertJsonPath('availableMonths.1.key', '2026-11');

        // API endpoint: previous month selector (?month=2026-11)
        $this->actingAs($doctor)
            ->getJson(route('dashboard.summary', ['month' => '2026-11']))
            ->assertOk()
            ->assertJson([
                'totalPatients' => 4,
                'reviewPending' => 0,
                'approvedReady' => 1,
                'draftsInactive' => 1,
                'month' => 'November 2026',
                'monthKey' => '2026-11',
                'currentMonthKey' => '2026-12',
                'isCurrentMonth' => false,
                'startOfMonth' => '2026-11-01 00:00:00',
                'endOfMonth' => '2026-11-30 23:59:59',
            ]);

        // API endpoint: empty month returns zeros cleanly
        $this->actingAs($doctor)
            ->getJson(route('dashboard.summary', ['month' => '2026-10']))
            ->assertOk()
            ->assertJson([
                'totalPatients' => 0,
                'reviewPending' => 0,
                'approvedReady' => 0,
                'draftsInactive' => 0,
                'month' => 'October 2026',
                'monthKey' => '2026-10',
                'isCurrentMonth' => false,
            ]);

        // API endpoint: invalid month format falls back safely to current month
        $this->actingAs($doctor)
            ->getJson(route('dashboard.summary', ['month' => 'invalid-month']))
            ->assertOk()
            ->assertJson([
                'month' => 'December 2026',
                'monthKey' => '2026-12',
                'isCurrentMonth' => true,
            ]);

        // Month rollover at midnight on the 1st automatically shifts to January 2027
        Carbon::setTestNow(Carbon::parse('2027-01-01 00:05:00', 'Asia/Kolkata'));
        $this->actingAs($doctor)
            ->getJson(route('dashboard.summary'))
            ->assertOk()
            ->assertJson([
                'totalPatients' => 0,
                'reviewPending' => 0,
                'approvedReady' => 0,
                'draftsInactive' => 0,
                'month' => 'January 2027',
                'shortMonth' => 'Jan 2027',
                'monthKey' => '2027-01',
                'currentMonthKey' => '2027-01',
                'isCurrentMonth' => true,
                'startOfMonth' => '2027-01-01 00:00:00',
                'endOfMonth' => '2027-01-31 23:59:59',
            ]);
    }

    public function test_dashboard_uses_single_server_side_pagination_with_full_consultant_options_and_sorting(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));

        $doctor = User::create([
            'name' => 'Dr. Pager',
            'email' => 'pager@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        // Oldest 5 admissions use DR. ALPHA (appear on page 2 by default id desc)
        for ($i = 1; $i <= 15; $i++) {
            Admission::create($this->admissionAttributes($doctor->id, [
                'patient_name' => sprintf('PATIENT %02d', $i),
                'uhid' => sprintf('GH-P-%02d', $i),
                'ip_no' => sprintf('2026/P%02d', $i),
                'admission_at' => '2026-12-' . str_pad((string) min($i, 28), 2, '0', STR_PAD_LEFT) . ' 10:00:00',
                'discharge_at' => $i <= 5 ? null : '2026-12-20 12:00:00',
                'consultant' => $i <= 5 ? 'DR. ALPHA' : 'DR. BETA',
                'status' => 'draft',
            ]));
        }

        // Default page 1: 10 rows, total 15, last_page 2, both consultants exposed
        $this->actingAs($doctor)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('filters.per_page', 10)
                ->where('admissions.total', 15)
                ->where('admissions.current_page', 1)
                ->where('admissions.last_page', 2)
                ->has('admissions.data', 10)
                ->where('consultantOptions', fn ($docs) => collect($docs)->contains('DR. ALPHA') && collect($docs)->contains('DR. BETA'))
            );

        // Page 2 returns remaining 5 rows
        $this->actingAs($doctor)
            ->get(route('dashboard', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('admissions.current_page', 2)
                ->has('admissions.data', 5)
            );

        // Explicit per_page=25 fits all 15 rows on 1 page
        $this->actingAs($doctor)
            ->get(route('dashboard', ['per_page' => 25]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.per_page', 25)
                ->where('admissions.last_page', 1)
                ->has('admissions.data', 15)
            );

        // Server-side sort ascending returns PATIENT 01 first
        $this->actingAs($doctor)
            ->get(route('dashboard', ['sort' => 'patient_name', 'dir' => 'asc']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort', 'patient_name')
                ->where('filters.dir', 'asc')
                ->where('admissions.data.0.patient_name', 'PATIENT 01')
            );

        // Server-side in_admission filter matches only the 5 undischarged rows
        $this->actingAs($doctor)
            ->get(route('dashboard', ['status' => 'in_admission']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('admissions.total', 5)
                ->has('admissions.data', 5)
            );
    }

    public function test_directory_json_endpoints_support_realtime_search_without_audit_log_spam(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));

        $this->getJson(route('dashboard.directory'))->assertUnauthorized();
        $this->getJson(route('admissions.directory'))->assertUnauthorized();

        $doctor = User::create([
            'name' => 'Dr. Live Search',
            'email' => 'livesearch@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'MRS. KAVITHA DEVI',
            'uhid' => 'GH-LS-01',
            'ip_no' => '2026/LS01',
            'admission_at' => '2026-12-10 09:00:00',
        ]));

        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'MR. SURESH KUMAR',
            'uhid' => 'GH-LS-02',
            'ip_no' => '2026/LS02',
            'admission_at' => '2026-11-10 09:00:00',
        ]));

        $this->actingAs($doctor)
            ->getJson(route('dashboard.directory', ['search' => 'KAVITHA']))
            ->assertOk()
            ->assertJsonPath('admissions.total', 1)
            ->assertJsonPath('admissions.data.0.patient_name', 'MRS. KAVITHA DEVI')
            ->assertJsonPath('filters.search', 'KAVITHA')
            ->assertJsonMissingPath('monthlySummary');

        // Dashboard defaults to current month; all_dates=1 includes November
        $this->actingAs($doctor)
            ->getJson(route('dashboard.directory', ['search' => 'SURESH']))
            ->assertOk()
            ->assertJsonPath('admissions.total', 0);

        $this->actingAs($doctor)
            ->getJson(route('dashboard.directory', ['search' => 'SURESH', 'all_dates' => 1]))
            ->assertOk()
            ->assertJsonPath('admissions.total', 1)
            ->assertJsonPath('admissions.data.0.patient_name', 'MR. SURESH KUMAR');

        // Archive JSON endpoint searches across all months by default
        $this->actingAs($doctor)
            ->getJson(route('admissions.directory', ['search' => 'SURESH']))
            ->assertOk()
            ->assertJsonPath('admissions.total', 1)
            ->assertJsonPath('admissions.data.0.patient_name', 'MR. SURESH KUMAR');

        // Lightweight all=1 preload endpoints return unpaginated rows for instant client-side search
        $this->actingAs($doctor)
            ->getJson(route('dashboard.directory', ['all' => 1]))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('truncated', false)
            ->assertJsonPath('rows.0.patient_name', 'MRS. KAVITHA DEVI');

        $this->actingAs($doctor)
            ->getJson(route('admissions.directory', ['all' => 1]))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('truncated', false);

        $this->assertDatabaseMissing('audit_logs', ['description' => 'GET /dashboard/directory (dashboard.directory) [200]']);
        $this->assertDatabaseMissing('audit_logs', ['description' => 'GET /admissions/directory (admissions.directory) [200]']);
    }

    public function test_dashboard_summary_returns_realtime_daily_admissions_for_every_day_of_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:30:00', 'Asia/Kolkata'));

        $doctor = User::create([
            'name' => 'Dr. Daily Stats',
            'email' => 'daily@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        // Day 1 (1 admission), Day 5 (2 admissions), Day 10 / Today (3 admissions), Nov 30 (excluded)
        Admission::create($this->admissionAttributes($doctor->id, [
            'uhid' => 'GH-D01', 'ip_no' => '2026/D01', 'admission_at' => '2026-11-30 23:30:00',
        ]));
        Admission::create($this->admissionAttributes($doctor->id, [
            'uhid' => 'GH-D02', 'ip_no' => '2026/D02', 'admission_at' => '2026-12-01 08:00:00',
        ]));
        Admission::create($this->admissionAttributes($doctor->id, [
            'uhid' => 'GH-D03', 'ip_no' => '2026/D03', 'admission_at' => '2026-12-05 09:00:00',
        ]));
        Admission::create($this->admissionAttributes($doctor->id, [
            'uhid' => 'GH-D04', 'ip_no' => '2026/D04', 'admission_at' => '2026-12-05 18:00:00',
        ]));
        foreach ([1, 2, 3] as $n) {
            Admission::create($this->admissionAttributes($doctor->id, [
                'uhid' => "GH-DT{$n}", 'ip_no' => "2026/DT{$n}", 'admission_at' => "2026-12-10 1{$n}:00:00",
            ]));
        }

        $res = $this->actingAs($doctor)
            ->getJson(route('dashboard.summary', ['month' => '2026-12']))
            ->assertOk()
            ->assertJsonPath('totalPatients', 6)
            ->assertJsonPath('todayAdmissions', 3)
            ->assertJsonPath('peakDay.day', 10)
            ->assertJsonPath('peakDay.count', 3)
            ->assertJsonPath('dailyAverage', 0.6);

        $days = $res->json('dailyAdmissions');
        $this->assertCount(31, $days);
        $this->assertSame(1, $days[0]['count']);
        $this->assertSame(0, $days[1]['count']);
        $this->assertSame(2, $days[4]['count']);
        $this->assertSame(3, $days[9]['count']);
        $this->assertTrue($days[9]['isToday']);
        $this->assertFalse($days[9]['isFuture']);
        $this->assertTrue($days[10]['isFuture']);

        // Confirm 30s live poll endpoint is excluded from HTTP audit logs
        $this->assertDatabaseMissing('audit_logs', ['description' => 'GET /dashboard/summary (dashboard.summary) [200]']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function admissionAttributes(int $userId, array $overrides = []): array
    {
        return array_merge([
            'patient_name' => 'TEST PATIENT',
            'uhid' => 'GH-9000',
            'ip_no' => '2026/9000',
            'age' => '32',
            'sex' => 'Female',
            'admission_at' => '2026-12-01 10:00:00',
            'consultant' => 'DR. AMBIKA',
            'department' => 'OBG',
            'diagnosis' => 'DIAGNOSIS',
            'procedure_done' => 'PROCEDURE',
            'format' => 'general',
            'surgery_type' => 'general',
            'status' => 'draft',
            'created_by' => $userId,
        ], $overrides);
    }
}
