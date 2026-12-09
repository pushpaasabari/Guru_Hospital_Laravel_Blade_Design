<?php

namespace Tests\Feature;

use App\Models\ClinicalStaff;
use App\Models\StaffAttendance;
use App\Models\StaffAttendanceMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $nurse;
    private ClinicalStaff $clinicalNurse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Hospital Admin',
            'email' => 'admin.att@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'administrator',
            'department' => 'Administration',
            'is_active' => true,
        ]);

        $this->nurse = User::create([
            'name' => 'Nurse Kavitha',
            'email' => 'kavitha.att@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'nursing_staff',
            'department' => 'Ward Care',
            'is_active' => true,
        ]);

        $this->clinicalNurse = ClinicalStaff::create([
            'name' => 'Sr. Meenakshi',
            'category' => 'staff_nurse',
            'roles' => ['staff_nurse'],
            'department' => 'Obstetrics',
            'phone' => '9876543210',
            'is_active' => true,
        ]);
    }

    public function test_admin_can_view_unified_roster_mark_attendance_and_export_csv(): void
    {
        $date = '2026-12-09';
        $month = '2026-12';

        $this->actingAs($this->admin)
            ->get(route('attendance.index', ['date' => $date]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Attendance/Index')
                ->where('canManageAttendance', true)
                ->where('selectedDate', $date)
                ->has('dailyRows', 3)
            );

        // Add custom non-login hospital staff member
        $this->actingAs($this->admin)
            ->post(route('attendance.members.store'), [
                'name' => 'Ward Attender Kumar',
                'role_label' => 'Ward Attender',
                'department' => 'Housekeeping',
                'phone' => '9000112233',
                'default_shift' => 'Night',
            ])
            ->assertRedirect();

        $customMember = StaffAttendanceMember::where('name', 'Ward Attender Kumar')->firstOrFail();
        $nurseMember = StaffAttendanceMember::where('user_id', $this->nurse->id)->firstOrFail();

        // Update & toggle custom member
        $this->actingAs($this->admin)
            ->put(route('attendance.members.update', $customMember), [
                'name' => 'Ward Attender S. Kumar',
                'role_label' => 'Senior Attender',
                'department' => 'ICU Support',
                'phone' => '9000112244',
                'default_shift' => 'Morning',
            ])
            ->assertRedirect();

        $this->assertSame('Ward Attender S. Kumar', $customMember->fresh()->name);

        $this->actingAs($this->admin)
            ->patch(route('attendance.members.toggle', $customMember))
            ->assertRedirect();
        $this->assertFalse((bool) $customMember->fresh()->is_active);

        $this->actingAs($this->admin)
            ->patch(route('attendance.members.toggle', $customMember))
            ->assertRedirect();
        $this->assertTrue((bool) $customMember->fresh()->is_active);

        // Mark single attendance and verify upsert on re-mark
        $this->actingAs($this->admin)
            ->post(route('attendance.mark'), [
                'staff_member_id' => $nurseMember->id,
                'attendance_date' => $date,
                'status' => 'present',
                'shift' => 'Morning',
                'check_in_time' => '08:15',
                'check_out_time' => '16:30',
                'notes' => 'On time',
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post(route('attendance.mark'), [
                'staff_member_id' => $nurseMember->id,
                'attendance_date' => $date,
                'status' => 'night_duty',
                'shift' => 'Night',
                'check_in_time' => '20:00',
                'check_out_time' => '07:00',
                'notes' => 'Switched to night duty',
            ])
            ->assertRedirect();

        $this->assertSame(
            1,
            StaffAttendance::where('staff_member_id', $nurseMember->id)->whereDate('attendance_date', $date)->count()
        );
        $this->assertSame(
            'night_duty',
            StaffAttendance::where('staff_member_id', $nurseMember->id)->whereDate('attendance_date', $date)->value('status')
        );

        // Bulk mark attendance
        $this->actingAs($this->admin)
            ->post(route('attendance.bulk'), [
                'attendance_date' => $date,
                'entries' => [
                    [
                        'staff_member_id' => $nurseMember->id,
                        'status' => 'present',
                        'shift' => 'Morning',
                        'check_in_time' => '08:00',
                        'check_out_time' => '16:00',
                    ],
                    [
                        'staff_member_id' => $customMember->id,
                        'status' => 'half_day',
                        'shift' => 'General',
                        'check_in_time' => '09:00',
                        'check_out_time' => '13:00',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertSame(
            'half_day',
            StaffAttendance::where('staff_member_id', $customMember->id)->whereDate('attendance_date', $date)->value('status')
        );

        // CSV Exports (Daily & Monthly)
        $dailyCsv = $this->actingAs($this->admin)
            ->get(route('attendance.export', ['scope' => 'daily', 'date' => $date]));
        $dailyCsv->assertOk();
        $this->assertStringContainsString('Nurse Kavitha', $dailyCsv->streamedContent());

        $monthlyCsv = $this->actingAs($this->admin)
            ->get(route('attendance.export', ['scope' => 'monthly', 'month' => $month]));
        $monthlyCsv->assertOk();
        $this->assertStringContainsString('Sr. Meenakshi', $monthlyCsv->streamedContent());
    }

    public function test_non_admin_sees_only_own_attendance_and_cannot_mutate(): void
    {
        $otherMember = StaffAttendanceMember::create([
            'name' => 'Attender Raj',
            'role_label' => 'Attender',
            'department' => 'Theatre',
            'default_shift' => 'General',
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->nurse)
            ->get(route('attendance.index', ['date' => '2026-12-09']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Attendance/Index')
                ->where('canManageAttendance', false)
                ->has('dailyRows', 1)
                ->where('dailyRows.0.name', 'Nurse Kavitha')
            );

        $nurseMember = StaffAttendanceMember::where('user_id', $this->nurse->id)->firstOrFail();

        $this->actingAs($this->nurse)
            ->post(route('attendance.mark'), [
                'staff_member_id' => $nurseMember->id,
                'attendance_date' => '2026-12-09',
                'status' => 'present',
                'shift' => 'General',
            ])
            ->assertForbidden();

        $this->actingAs($this->nurse)
            ->post(route('attendance.bulk'), [
                'attendance_date' => '2026-12-09',
                'entries' => [
                    ['staff_member_id' => $nurseMember->id, 'status' => 'present', 'shift' => 'General'],
                ],
            ])
            ->assertForbidden();

        $this->actingAs($this->nurse)
            ->post(route('attendance.members.store'), [
                'name' => 'Unauthorized',
                'default_shift' => 'General',
            ])
            ->assertForbidden();

        $this->actingAs($this->nurse)
            ->put(route('attendance.members.update', $otherMember), [
                'name' => 'Tampered',
                'default_shift' => 'General',
            ])
            ->assertForbidden();

        $this->actingAs($this->nurse)
            ->patch(route('attendance.members.toggle', $otherMember))
            ->assertForbidden();
    }
}
