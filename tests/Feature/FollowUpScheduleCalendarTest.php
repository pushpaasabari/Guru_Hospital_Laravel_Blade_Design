<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\ClinicalStaff;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FollowUpScheduleCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guests_are_redirected_from_schedule_calendar_and_weekly_export(): void
    {
        $this->get('/schedule-calendar')->assertRedirect('/login');
        $this->get('/schedule-calendar/weekly-export')->assertRedirect('/login');
        $this->get('/schedule-calendar/daily-export')->assertRedirect('/login');
    }

    public function test_calendar_extracts_stent_review_and_suture_removal_schedules_and_groups_by_doctor(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 10:00:00', 'Asia/Kolkata'));

        $doctor = User::create([
            'name' => 'Dr. Scheduler Admin',
            'email' => 'scheduler@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        ClinicalStaff::create([
            'name' => 'DR. N. JAYAPRAKASH',
            'category' => 'consultant_doctor',
            'roles' => ['consultant_doctor', 'surgeon'],
            'department' => 'Urology',
            'is_active' => true,
        ]);

        // 1. Explicit Stent Removal (Dec 9)
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'PATIENT STENT EXPLICIT',
            'uhid' => 'GH-SC-01',
            'ip_no' => '2026/6101',
            'consultant' => 'DR. N. JAYAPRAKASH',
            'department' => 'Urology',
            'procedure_done' => 'URSL + DJ STENTING',
            'stent_removal_date' => '2026-12-09',
            'discharge_at' => '2026-11-15 11:00:00',
            'status' => 'generated',
        ]));

        // 2. Estimated Stent Removal (Discharge Nov 12 + 30 days = Dec 12)
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'PATIENT STENT ESTIMATED',
            'uhid' => 'GH-SC-02',
            'ip_no' => '2026/6102',
            'consultant' => 'DR. N. JAYAPRAKASH',
            'department' => 'Urology',
            'procedure_done' => 'PCNL WITH DJ STENT',
            'stent_removal_date' => null,
            'discharge_at' => '2026-11-12 10:00:00',
            'status' => 'approved',
        ]));

        // 3. Explicit Suture Removal (Dec 10) with matching follow_up text (must not duplicate on Dec 10)
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'PATIENT SUTURE REMOVAL',
            'uhid' => 'GH-SC-03',
            'ip_no' => '2026/6103',
            'consultant' => 'DR. K. AMBIKA JAYAPRAKASH',
            'department' => 'Obstetrics & Gynaecology',
            'surgery_type' => 'delivery',
            'procedure_done' => 'Emergency LSCS',
            'suture_removal_date' => '2026-12-10',
            'follow_up' => 'Review after one week for Suture Removal (10.12.2026)',
            'discharge_advice' => "Exclusive breast feeding for 6 months\nPost natal exercise",
            'discharge_at' => '2026-12-03 14:00:00',
            'status' => 'generated',
        ]));

        // 4. Medical Review using shared Stage 5 review date picker (Dec 11)
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'PATIENT MEDICAL REVIEW',
            'uhid' => 'GH-SC-04',
            'ip_no' => '2026/6104',
            'consultant' => 'DR. K. AMBIKA JAYAPRAKASH',
            'department' => 'General Medicine',
            'surgery_type' => 'medical',
            'procedure_done' => 'Conservative Management',
            'suture_removal_date' => '2026-12-11',
            'discharge_at' => '2026-12-04 12:00:00',
            'status' => 'approved',
        ]));

        // 5. Relative Follow-Up Review ("Review after 10 days" from Dec 1 discharge => Dec 11)
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'PATIENT RELATIVE REVIEW',
            'uhid' => 'GH-SC-05',
            'ip_no' => '2026/6105',
            'consultant' => 'DR. K. AMBIKA JAYAPRAKASH',
            'department' => 'Obstetrics & Gynaecology',
            'surgery_type' => 'other',
            'procedure_done' => 'Diagnostic Laparoscopy',
            'follow_up' => 'Review after 10 days',
            'discharge_advice' => 'Exclusive breast feeding for 6 months',
            'discharge_at' => '2026-12-01 09:30:00',
            'status' => 'generated',
        ]));

        // 6. Superseded admission must never appear
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'PATIENT SUPERSEDED IGNORED',
            'uhid' => 'GH-SC-06',
            'ip_no' => '2026/6106',
            'consultant' => 'DR. N. JAYAPRAKASH',
            'stent_removal_date' => '2026-12-09',
            'status' => 'superseded',
        ]));

        $this->actingAs($doctor)
            ->get(route('schedules.calendar', ['month' => '2026-12', 'week' => '2026-12-07']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Schedules/Calendar')
                ->where('calendar.monthKey', '2026-12')
                ->where('calendar.weekStart', '2026-12-07')
                ->where('calendar.weekEnd', '2026-12-13')
                ->where('calendar.summary.total', 5)
                ->where('calendar.summary.stent_removal', 2)
                ->where('calendar.summary.review', 2)
                ->where('calendar.summary.suture_removal', 1)
                ->where('calendar.summary.doctors_count', 2)
                ->has('calendar.doctorGroups', 2)
                ->where('calendar.doctorGroups.0.doctor_name', 'DR. K. AMBIKA JAYAPRAKASH')
                ->where('calendar.doctorGroups.0.total_count', 3)
                ->where('calendar.doctorGroups.1.doctor_name', 'DR. N. JAYAPRAKASH')
                ->where('calendar.doctorGroups.1.total_count', 2)
            );

        // Filter by schedule type = stent_removal
        $this->actingAs($doctor)
            ->get(route('schedules.calendar', ['month' => '2026-12', 'type' => 'stent_removal']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('calendar.summary.total', 2)
                ->where('calendar.summary.stent_removal', 2)
                ->where('calendar.summary.review', 0)
                ->where('calendar.summary.suture_removal', 0)
            );

        // Filter by doctor = AMBIKA
        $this->actingAs($doctor)
            ->get(route('schedules.calendar', ['view' => 'week', 'week' => '2026-12-07', 'doctor' => 'AMBIKA']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('calendar.summary.total', 3)
                ->has('calendar.doctorGroups', 1)
                ->where('calendar.doctorGroups.0.doctor_name', 'DR. K. AMBIKA JAYAPRAKASH')
            );
    }

    public function test_weekly_doctor_wise_schedule_exports_csv_pdf_and_image(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 10:00:00', 'Asia/Kolkata'));

        $doctor = User::create([
            'name' => 'Dr. Weekly Export Lead',
            'email' => 'weekly-export@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'WEEKLY STENT CASE',
            'uhid' => 'GH-WK-01',
            'ip_no' => '2026/7101',
            'consultant' => 'DR. N. JAYAPRAKASH',
            'department' => 'Urology',
            'procedure_done' => 'URSL + DJ STENTING',
            'stent_removal_date' => '2026-12-09',
            'discharge_at' => '2026-11-15 11:00:00',
            'status' => 'generated',
        ]));

        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'WEEKLY SUTURE CASE',
            'uhid' => 'GH-WK-02',
            'ip_no' => '2026/7102',
            'consultant' => 'DR. K. AMBIKA JAYAPRAKASH',
            'department' => 'Obstetrics & Gynaecology',
            'surgery_type' => 'delivery',
            'procedure_done' => 'Elective LSCS',
            'suture_removal_date' => '2026-12-10',
            'discharge_at' => '2026-12-03 10:00:00',
            'status' => 'approved',
        ]));

        // CSV Export (past dates must not display "Overdue")
        $csvResp = $this->actingAs($doctor)->get(route('schedules.weekly-export', [
            'week' => '2026-12-07',
            'format' => 'csv',
        ]));
        $csvResp->assertOk();
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('Doctor Name', $csv);
        $this->assertStringContainsString('WEEKLY STENT CASE', $csv);
        $this->assertStringContainsString('WEEKLY SUTURE CASE', $csv);
        $this->assertStringContainsString('Stent Removal', $csv);
        $this->assertStringContainsString('Suture Removal', $csv);
        $this->assertStringNotContainsStringIgnoringCase('overdue', $csv);

        // Blade template must not render any Overdue label even for past-dated events
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'PAST FOLLOWUP CASE',
            'uhid' => 'GH-WK-03',
            'ip_no' => '2026/7103',
            'consultant' => 'DR. N. JAYAPRAKASH',
            'stent_removal_date' => '2026-12-07',
            'status' => 'approved',
        ]));
        $calendar = app(\App\Services\FollowUpScheduleService::class)->buildCalendarData([
            'view' => 'week',
            'week' => '2026-12-07',
        ]);
        $weeklyHtml = view('pdf.weekly-schedule-doctor-wise', [
            'calendar' => $calendar,
            'doctorGroups' => $calendar['doctorGroups'],
            'weekDays' => $calendar['weekDays'],
            'weekSummary' => $calendar['weekSummary'],
            'isPdf' => true,
        ])->render();
        $this->assertStringContainsString('PAST FOLLOWUP CASE', $weeklyHtml);
        $this->assertStringNotContainsStringIgnoringCase('overdue', $weeklyHtml);

        // Playwright A4 Landscape PDF Export (all doctors doctor-wise)
        $pdfResp = $this->actingAs($doctor)->get(route('schedules.weekly-export', [
            'week' => '2026-12-07',
            'format' => 'pdf',
        ]));
        $pdfResp->assertOk();
        $this->assertEquals('application/pdf', (string) $pdfResp->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());

        // Playwright High-Res PNG Image Export (single doctor filtered)
        $imgResp = $this->actingAs($doctor)->get(route('schedules.weekly-export', [
            'week' => '2026-12-07',
            'doctor' => 'JAYAPRAKASH',
            'format' => 'image',
        ]));
        $imgResp->assertOk();
        $this->assertEquals('image/png', (string) $imgResp->headers->get('content-type'));
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", (string) $imgResp->getContent());
    }

    public function test_one_day_follow_up_schedule_exports_csv_pdf_and_image_for_selected_day_only(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 10:00:00', 'Asia/Kolkata'));

        $doctor = User::create([
            'name' => 'Dr. Daily Export Lead',
            'email' => 'daily-export@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        // Scheduled on target day: 2026-12-09
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'TARGET DAY STENT PATIENT',
            'uhid' => 'GH-DY-01',
            'ip_no' => '2026/7201',
            'consultant' => 'DR. N. JAYAPRAKASH',
            'department' => 'Urology',
            'procedure_done' => 'URSL + DJ STENT',
            'stent_removal_date' => '2026-12-09',
            'status' => 'generated',
        ]));

        // Scheduled on DIFFERENT day in same week: 2026-12-10 (must be excluded from 2026-12-09 export)
        Admission::create($this->admissionAttributes($doctor->id, [
            'patient_name' => 'OTHER DAY SUTURE PATIENT',
            'uhid' => 'GH-DY-02',
            'ip_no' => '2026/7202',
            'consultant' => 'DR. K. AMBIKA JAYAPRAKASH',
            'department' => 'Obstetrics & Gynaecology',
            'suture_removal_date' => '2026-12-10',
            'status' => 'approved',
        ]));

        // CSV Export strictly for 2026-12-09
        $csvResp = $this->actingAs($doctor)->get(route('schedules.daily-export', [
            'date' => '2026-12-09',
            'format' => 'csv',
        ]));
        $csvResp->assertOk();
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('TARGET DAY STENT PATIENT', $csv);
        $this->assertStringNotContainsString('OTHER DAY SUTURE PATIENT', $csv);
        $this->assertStringNotContainsStringIgnoringCase('overdue', $csv);

        // Daily Blade template must only contain selected day's patients and never show Overdue
        $daily = app(\App\Services\FollowUpScheduleService::class)->buildDailyScheduleData([
            'date' => '2026-12-09',
        ]);
        $dailyHtml = view('pdf.daily-schedule-doctor-wise', [
            'daily' => $daily,
            'doctorGroups' => $daily['doctorGroups'],
            'summary' => $daily['summary'],
            'isPdf' => true,
        ])->render();
        $this->assertStringContainsString('TARGET DAY STENT PATIENT', $dailyHtml);
        $this->assertStringNotContainsString('OTHER DAY SUTURE PATIENT', $dailyHtml);
        $this->assertStringNotContainsStringIgnoringCase('overdue', $dailyHtml);

        // Playwright A4 Landscape PDF Export (One-Day)
        $pdfResp = $this->actingAs($doctor)->get(route('schedules.daily-export', [
            'date' => '2026-12-09',
            'format' => 'pdf',
        ]));
        $pdfResp->assertOk();
        $this->assertSame('application/pdf', (string) $pdfResp->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());

        // Playwright PNG Image Export (One-Day)
        $imgResp = $this->actingAs($doctor)->get(route('schedules.daily-export', [
            'date' => '2026-12-09',
            'format' => 'image',
        ]));
        $imgResp->assertOk();
        $this->assertSame('image/png', (string) $imgResp->headers->get('content-type'));
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", (string) $imgResp->getContent());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function admissionAttributes(int $userId, array $overrides = []): array
    {
        return array_merge([
            'patient_name' => 'SCHEDULE TEST PATIENT',
            'uhid' => 'GH-SC-99',
            'ip_no' => '2026/6999',
            'age' => '34',
            'sex' => 'Female',
            'admission_at' => '2026-11-28 09:00:00',
            'discharge_at' => '2026-12-01 12:00:00',
            'consultant' => 'DR. K. AMBIKA JAYAPRAKASH',
            'department' => 'Obstetrics & Gynaecology',
            'diagnosis' => 'CLINICAL DIAGNOSIS',
            'procedure_done' => 'PROCEDURE',
            'format' => 'general',
            'surgery_type' => 'other',
            'status' => 'approved',
            'created_by' => $userId,
        ], $overrides);
    }
}
