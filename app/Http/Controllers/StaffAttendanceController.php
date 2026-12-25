<?php

namespace App\Http\Controllers;

use App\Models\ClinicalStaff;
use App\Models\StaffAttendance;
use App\Models\StaffAttendanceMember;
use App\Models\User;
use App\Services\AuditService;
use App\Support\SecurityInputSanitizer;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use App\Support\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffAttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $isAdmin = $user->isAdmin();

        if ($isAdmin) {
            $this->syncUnifiedRoster($user);
        } else {
            $this->ensureMemberForUser($user);
        }

        $selectedDate = $this->resolveDate($request->query('date'));
        $selectedMonth = $this->resolveMonth($request->query('month'), substr($selectedDate, 0, 7));
        $viewMode = $request->query('view') === 'monthly' ? 'monthly' : 'daily';
        $search = trim((string) $request->query('search', ''));
        $departmentFilter = trim((string) $request->query('department', ''));

        $membersQuery = StaffAttendanceMember::query()
            ->when(!$isAdmin, fn ($q) => $q->where('user_id', $user->id))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('name', 'like', $like)
                        ->orWhere('role_label', 'like', $like)
                        ->orWhere('department', 'like', $like);
                });
            })
            ->when($departmentFilter !== '', fn ($q) => $q->where('department', $departmentFilter))
            ->orderByDesc('is_active')
            ->orderBy('name');

        $members = $membersQuery->get();

        $departments = StaffAttendanceMember::query()
            ->when(!$isAdmin, fn ($q) => $q->where('user_id', $user->id))
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department')
            ->values();

        // Load Daily Attendance records keyed by staff_member_id
        $dailyRecords = StaffAttendance::query()
            ->whereDate('attendance_date', $selectedDate)
            ->whereIn('staff_member_id', $members->pluck('id'))
            ->with('marker:id,name')
            ->get()
            ->keyBy('staff_member_id');

        $dailyRows = $members->map(function (StaffAttendanceMember $member) use ($dailyRecords) {
            /** @var StaffAttendance|null $rec */
            $rec = $dailyRecords->get($member->id);

            return [
                'member_id' => $member->id,
                'user_id' => $member->user_id,
                'clinical_staff_id' => $member->clinical_staff_id,
                'name' => $member->name,
                'role_label' => $member->role_label ?: 'Hospital Staff',
                'department' => $member->department ?: 'General',
                'phone' => $member->phone,
                'default_shift' => $member->default_shift ?: 'General',
                'is_active' => (bool) $member->is_active,
                'attendance_id' => $rec?->id,
                'status' => $rec?->status ?? 'unmarked',
                'shift' => $rec?->shift ?? ($member->default_shift ?: 'General'),
                'check_in_time' => $rec?->check_in_time ?? '',
                'check_out_time' => $rec?->check_out_time ?? '',
                'notes' => $rec?->notes ?? '',
                'marked_by_name' => $rec?->marker?->name,
                'updated_at' => $rec?->updated_at?->toIso8601String(),
            ];
        })->values();

        $activeDailyRows = $dailyRows->where('is_active', true);
        $summary = [
            'total_staff' => $activeDailyRows->count(),
            'present' => $activeDailyRows->whereIn('status', ['present', 'on_duty'])->count(),
            'night_duty' => $activeDailyRows->where('status', 'night_duty')->count(),
            'half_day' => $activeDailyRows->where('status', 'half_day')->count(),
            'leave' => $activeDailyRows->where('status', 'leave')->count(),
            'absent' => $activeDailyRows->where('status', 'absent')->count(),
            'unmarked' => $activeDailyRows->where('status', 'unmarked')->count(),
        ];

        // Load Monthly Summary Matrix for the selected month
        [$yearNum, $monthNum] = array_map('intval', explode('-', $selectedMonth));
        $monthStart = Carbon::createFromDate($yearNum, $monthNum, 1)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $daysInMonth = $monthStart->daysInMonth;

        $monthlyRecords = StaffAttendance::query()
            ->whereBetween('attendance_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->whereIn('staff_member_id', $members->pluck('id'))
            ->get()
            ->groupBy('staff_member_id');

        $monthlyRows = $members->where('is_active', true)->values()->map(function (StaffAttendanceMember $member) use ($monthlyRecords, $daysInMonth, $selectedMonth) {
            $memberRecords = ($monthlyRecords->get($member->id) ?? collect())->keyBy(
                fn (StaffAttendance $row) => $row->attendance_date?->format('d')
            );

            $days = [];
            $presentDays = 0;
            $halfDays = 0;
            $absentDays = 0;
            $leaveDays = 0;
            $nightDays = 0;

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $dayKey = str_pad((string) $d, 2, '0', STR_PAD_LEFT);
                /** @var StaffAttendance|null $rec */
                $rec = $memberRecords->get($dayKey);
                $st = $rec?->status ?? null;
                $days[(string) $d] = $st;

                if (in_array($st, ['present', 'on_duty'], true)) {
                    $presentDays++;
                } elseif ($st === 'night_duty') {
                    $nightDays++;
                } elseif ($st === 'half_day') {
                    $halfDays++;
                } elseif ($st === 'absent') {
                    $absentDays++;
                } elseif ($st === 'leave') {
                    $leaveDays++;
                }
            }

            return [
                'member_id' => $member->id,
                'name' => $member->name,
                'role_label' => $member->role_label ?: 'Hospital Staff',
                'department' => $member->department ?: 'General',
                'month' => $selectedMonth,
                'days' => $days,
                'totals' => [
                    'present' => $presentDays,
                    'night_duty' => $nightDays,
                    'half_day' => $halfDays,
                    'leave' => $leaveDays,
                    'absent' => $absentDays,
                ],
            ];
        })->values();

        return Inertia::render('Attendance/Index', [
            'canManageAttendance' => $isAdmin,
            'selectedDate' => $selectedDate,
            'selectedMonth' => $selectedMonth,
            'daysInMonth' => $daysInMonth,
            'viewMode' => $viewMode,
            'filters' => [
                'search' => $search,
                'department' => $departmentFilter,
            ],
            'departments' => $departments,
            'summary' => $summary,
            'dailyRows' => $dailyRows,
            'monthlyRows' => $monthlyRows,
        ]);
    }

    public function markSingle(Request $request): RedirectResponse
    {
        $actor = $this->ensureAdmin($request);

        $request->merge([
            'attendance_date' => $this->resolveDate($request->input('attendance_date')),
            'shift' => SecurityInputSanitizer::cleanText($request->input('shift', 'General')) ?: 'General',
            'check_in_time' => $this->sanitizeTime($request->input('check_in_time')),
            'check_out_time' => $this->sanitizeTime($request->input('check_out_time')),
            'notes' => SecurityInputSanitizer::cleanNullableText($request->input('notes')),
        ]);

        $validated = $request->validate([
            'staff_member_id' => ['required', 'integer', 'exists:staff_attendance_members,id'],
            'attendance_date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(StaffAttendance::STATUSES)],
            'shift' => ['required', 'string', 'max:30'],
            'check_in_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'check_out_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $member = StaffAttendanceMember::findOrFail($validated['staff_member_id']);

        $record = StaffAttendance::updateOrCreate(
            [
                'staff_member_id' => $member->id,
                'attendance_date' => $validated['attendance_date'],
            ],
            [
                'status' => $validated['status'],
                'shift' => $validated['shift'],
                'check_in_time' => $validated['check_in_time'],
                'check_out_time' => $validated['check_out_time'],
                'notes' => $validated['notes'],
                'marked_by' => $actor->id,
            ]
        );

        AuditService::log(
            'attendance.marked',
            'StaffAttendance',
            $record->id,
            "Marked {$member->name} as {$record->status} for {$validated['attendance_date']} by {$actor->name}"
        );

        return back()->with('status', "Attendance updated for {$member->name} ({$validated['attendance_date']}).");
    }

    public function markBulk(Request $request): RedirectResponse
    {
        $actor = $this->ensureAdmin($request);

        $date = $this->resolveDate($request->input('attendance_date'));
        $rawEntries = $request->input('entries', []);

        if (!is_array($rawEntries) || empty($rawEntries)) {
            return back()->with('error', 'No attendance entries were submitted.');
        }

        $sanitizedEntries = [];
        foreach ($rawEntries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $sanitizedEntries[] = [
                'staff_member_id' => (int) ($entry['staff_member_id'] ?? 0),
                'status' => (string) ($entry['status'] ?? ''),
                'shift' => SecurityInputSanitizer::cleanText($entry['shift'] ?? 'General') ?: 'General',
                'check_in_time' => $this->sanitizeTime($entry['check_in_time'] ?? null),
                'check_out_time' => $this->sanitizeTime($entry['check_out_time'] ?? null),
                'notes' => SecurityInputSanitizer::cleanNullableText($entry['notes'] ?? null),
            ];
        }

        $request->merge([
            'attendance_date' => $date,
            'entries' => $sanitizedEntries,
        ]);

        $validated = $request->validate([
            'attendance_date' => ['required', 'date_format:Y-m-d'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.staff_member_id' => ['required', 'integer', 'exists:staff_attendance_members,id'],
            'entries.*.status' => ['required', Rule::in(StaffAttendance::STATUSES)],
            'entries.*.shift' => ['required', 'string', 'max:30'],
            'entries.*.check_in_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'entries.*.check_out_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'entries.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $count = 0;
        DB::transaction(function () use ($validated, $actor, &$count) {
            foreach ($validated['entries'] as $row) {
                StaffAttendance::updateOrCreate(
                    [
                        'staff_member_id' => $row['staff_member_id'],
                        'attendance_date' => $validated['attendance_date'],
                    ],
                    [
                        'status' => $row['status'],
                        'shift' => $row['shift'],
                        'check_in_time' => $row['check_in_time'],
                        'check_out_time' => $row['check_out_time'],
                        'notes' => $row['notes'],
                        'marked_by' => $actor->id,
                    ]
                );
                $count++;
            }

            AuditService::log(
                'attendance.bulk_marked',
                'StaffAttendance',
                null,
                "Saved daily attendance register ({$count} staff) for {$validated['attendance_date']} by {$actor->name}"
            );
        });

        return back()->with('status', "Saved daily attendance for {$count} staff member(s) on {$date}.");
    }

    public function storeMember(Request $request): RedirectResponse
    {
        $actor = $this->ensureAdmin($request);

        $request->merge([
            'name' => SecurityInputSanitizer::cleanText($request->input('name')),
            'role_label' => SecurityInputSanitizer::cleanNullableText($request->input('role_label')),
            'department' => SecurityInputSanitizer::cleanNullableText($request->input('department')),
            'phone' => SecurityInputSanitizer::cleanNullableText($request->input('phone')),
            'default_shift' => SecurityInputSanitizer::cleanText($request->input('default_shift', 'General')) ?: 'General',
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'role_label' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'default_shift' => ['required', Rule::in(StaffAttendanceMember::SHIFTS)],
        ]);

        $member = StaffAttendanceMember::create([
            ...$validated,
            'is_active' => true,
            'created_by' => $actor->id,
        ]);

        AuditService::log(
            'attendance.member_added',
            'StaffAttendanceMember',
            $member->id,
            "Added staff member '{$member->name}' to attendance roster by {$actor->name}"
        );

        return back()->with('status', "Added '{$member->name}' to the Daily Staff Attendance register.");
    }

    public function updateMember(Request $request, StaffAttendanceMember $member): RedirectResponse
    {
        $actor = $this->ensureAdmin($request);

        $request->merge([
            'name' => SecurityInputSanitizer::cleanText($request->input('name')),
            'role_label' => SecurityInputSanitizer::cleanNullableText($request->input('role_label')),
            'department' => SecurityInputSanitizer::cleanNullableText($request->input('department')),
            'phone' => SecurityInputSanitizer::cleanNullableText($request->input('phone')),
            'default_shift' => SecurityInputSanitizer::cleanText($request->input('default_shift', 'General')) ?: 'General',
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'role_label' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'default_shift' => ['required', Rule::in(StaffAttendanceMember::SHIFTS)],
        ]);

        $member->update($validated);

        AuditService::log(
            'attendance.member_updated',
            'StaffAttendanceMember',
            $member->id,
            "Updated attendance roster profile for '{$member->name}' by {$actor->name}"
        );

        return back()->with('status', "Updated staff details for '{$member->name}'.");
    }

    public function toggleMember(Request $request, StaffAttendanceMember $member): RedirectResponse
    {
        $actor = $this->ensureAdmin($request);

        $member->is_active = !$member->is_active;
        $member->save();

        AuditService::log(
            'attendance.member_toggled',
            'StaffAttendanceMember',
            $member->id,
            "Staff member '{$member->name}' set to " . ($member->is_active ? 'Active' : 'Inactive') . " in attendance by {$actor->name}"
        );

        return back()->with(
            'status',
            "Staff member '{$member->name}' " . ($member->is_active ? 'activated' : 'deactivated') . '.'
        );
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $user = $request->user();
        $isAdmin = $user->isAdmin();

        $selectedDate = $this->resolveDate($request->query('date'));
        $selectedMonth = $this->resolveMonth($request->query('month'), substr($selectedDate, 0, 7));
        $scope = $request->query('scope') === 'monthly' ? 'monthly' : 'daily';

        $members = StaffAttendanceMember::query()
            ->when(!$isAdmin, fn ($q) => $q->where('user_id', $user->id))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $filename = $scope === 'monthly'
            ? "Guru_Hospital_Attendance_{$selectedMonth}.csv"
            : "Guru_Hospital_Attendance_{$selectedDate}.csv";

        return response()->streamDownload(function () use ($scope, $selectedDate, $selectedMonth, $members) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            if ($scope === 'monthly') {
                [$y, $m] = array_map('intval', explode('-', $selectedMonth));
                $monthStart = Carbon::createFromDate($y, $m, 1)->startOfMonth();
                $monthEnd = $monthStart->copy()->endOfMonth();
                $daysInMonth = $monthStart->daysInMonth;

                $header = ['Staff Name', 'Role / Designation', 'Department'];
                for ($d = 1; $d <= $daysInMonth; $d++) {
                    $header[] = str_pad((string) $d, 2, '0', STR_PAD_LEFT);
                }
                array_push($header, 'Present', 'Night Duty', 'Half Day', 'Leave', 'Absent');
                fputcsv($out, CsvSanitizer::row($header));

                $grouped = StaffAttendance::query()
                    ->whereBetween('attendance_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                    ->whereIn('staff_member_id', $members->pluck('id'))
                    ->get()
                    ->groupBy('staff_member_id');

                $shortCodes = [
                    'present' => 'P',
                    'on_duty' => 'OD',
                    'night_duty' => 'ND',
                    'half_day' => 'HD',
                    'leave' => 'L',
                    'absent' => 'A',
                ];

                foreach ($members as $member) {
                    $recs = ($grouped->get($member->id) ?? collect())->keyBy(
                        fn (StaffAttendance $r) => (int) $r->attendance_date?->format('j')
                    );
                    $row = [$member->name, $member->role_label ?: 'Hospital Staff', $member->department ?: 'General'];
                    $p = $nd = $hd = $l = $a = 0;

                    for ($d = 1; $d <= $daysInMonth; $d++) {
                        /** @var StaffAttendance|null $rec */
                        $rec = $recs->get($d);
                        $st = $rec?->status;
                        $row[] = $st ? ($shortCodes[$st] ?? strtoupper($st)) : '-';
                        if (in_array($st, ['present', 'on_duty'], true)) {
                            $p++;
                        } elseif ($st === 'night_duty') {
                            $nd++;
                        } elseif ($st === 'half_day') {
                            $hd++;
                        } elseif ($st === 'leave') {
                            $l++;
                        } elseif ($st === 'absent') {
                            $a++;
                        }
                    }

                    array_push($row, $p, $nd, $hd, $l, $a);
                    fputcsv($out, CsvSanitizer::row($row));
                }
            } else {
                fputcsv($out, CsvSanitizer::row(['Date', 'Staff Name', 'Role / Designation', 'Department', 'Status', 'Shift', 'Check In', 'Check Out', 'Notes']));

                $daily = StaffAttendance::query()
                    ->whereDate('attendance_date', $selectedDate)
                    ->whereIn('staff_member_id', $members->pluck('id'))
                    ->get()
                    ->keyBy('staff_member_id');

                foreach ($members as $member) {
                    /** @var StaffAttendance|null $rec */
                    $rec = $daily->get($member->id);
                    fputcsv($out, CsvSanitizer::row([
                        $selectedDate,
                        $member->name,
                        $member->role_label ?: 'Hospital Staff',
                        $member->department ?: 'General',
                        $rec ? strtoupper(str_replace('_', ' ', $rec->status)) : 'UNMARKED',
                        $rec?->shift ?? ($member->default_shift ?: 'General'),
                        $rec?->check_in_time ?: '',
                        $rec?->check_out_time ?: '',
                        $rec?->notes ?: '',
                    ]));
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function ensureAdmin(Request $request): User
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            abort(403, 'Only Administrators can record or manage hospital staff attendance.');
        }

        return $user;
    }

    private function syncUnifiedRoster(User $actor): void
    {
        $existingMembers = StaffAttendanceMember::all();
        $byUserId = $existingMembers->whereNotNull('user_id')->keyBy('user_id');
        $byClinicalId = $existingMembers->whereNotNull('clinical_staff_id')->keyBy('clinical_staff_id');
        $byNormName = $existingMembers->keyBy(fn (StaffAttendanceMember $m) => $this->normalizeName($m->name));

        foreach (ClinicalStaff::where('is_active', true)->orderBy('name')->get() as $cs) {
            if ($byClinicalId->has($cs->id)) {
                continue;
            }

            $roleLabel = !empty($cs->role_labels)
                ? implode(', ', $cs->role_labels)
                : (ClinicalStaff::ROLES[$cs->category] ?? ucwords(str_replace('_', ' ', (string) $cs->category)));

            $normName = $this->normalizeName($cs->name);
            /** @var StaffAttendanceMember|null $nameMatch */
            $nameMatch = $byNormName->get($normName);

            if ($nameMatch && !$nameMatch->clinical_staff_id) {
                $nameMatch->update([
                    'clinical_staff_id' => $cs->id,
                    'role_label' => $nameMatch->role_label ?: $roleLabel,
                    'department' => $nameMatch->department ?: $cs->department,
                    'phone' => $nameMatch->phone ?: $cs->phone,
                ]);
                $byClinicalId->put($cs->id, $nameMatch);
                continue;
            }

            $created = StaffAttendanceMember::create([
                'clinical_staff_id' => $cs->id,
                'name' => $cs->name,
                'role_label' => $roleLabel ?: 'Clinical Staff',
                'department' => $cs->department ?: 'Clinical',
                'phone' => $cs->phone,
                'default_shift' => 'General',
                'is_active' => true,
                'created_by' => $actor->id,
            ]);
            $byClinicalId->put($cs->id, $created);
            $byNormName->put($normName, $created);
        }

        foreach (User::where('is_active', true)->orderBy('name')->get() as $u) {
            if ($byUserId->has($u->id)) {
                continue;
            }

            $normName = $this->normalizeName($u->name);
            /** @var StaffAttendanceMember|null $nameMatch */
            $nameMatch = $byNormName->get($normName);

            if ($nameMatch && !$nameMatch->user_id) {
                $nameMatch->update([
                    'user_id' => $u->id,
                    'department' => $nameMatch->department ?: $u->department,
                ]);
                $byUserId->put($u->id, $nameMatch);
                continue;
            }

            $created = StaffAttendanceMember::create([
                'user_id' => $u->id,
                'name' => $u->name,
                'role_label' => ucwords(str_replace('_', ' ', (string) $u->role)),
                'department' => $u->department ?: 'General',
                'default_shift' => 'General',
                'is_active' => true,
                'created_by' => $actor->id,
            ]);
            $byUserId->put($u->id, $created);
            $byNormName->put($normName, $created);
        }
    }

    private function ensureMemberForUser(User $user): void
    {
        if (StaffAttendanceMember::where('user_id', $user->id)->exists()) {
            return;
        }

        $normName = $this->normalizeName($user->name);
        $nameMatch = StaffAttendanceMember::all()
            ->first(fn (StaffAttendanceMember $m) => $this->normalizeName($m->name) === $normName && !$m->user_id);

        if ($nameMatch) {
            $nameMatch->update(['user_id' => $user->id]);
            return;
        }

        StaffAttendanceMember::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'role_label' => ucwords(str_replace('_', ' ', (string) $user->role)),
            'department' => $user->department ?: 'General',
            'default_shift' => 'General',
            'is_active' => true,
        ]);
    }

    private function normalizeName(string $name): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($name), 'UTF-8')) ?? '';
    }

    private function resolveDate(?string $input): string
    {
        if ($input && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($input))) {
            try {
                return Carbon::createFromFormat('Y-m-d', trim($input))->toDateString();
            } catch (\Throwable) {
            }
        }

        return now()->toDateString();
    }

    private function resolveMonth(?string $input, string $fallbackMonth): string
    {
        if ($input && preg_match('/^\d{4}-\d{2}$/', trim($input))) {
            try {
                return Carbon::createFromFormat('Y-m', trim($input))->format('Y-m');
            } catch (\Throwable) {
            }
        }

        return $fallbackMonth;
    }

    private function sanitizeTime(mixed $value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }
        $clean = trim((string) $value);
        if ($clean === '') {
            return null;
        }

        return preg_match('/^\d{2}:\d{2}$/', $clean) ? $clean : null;
    }
}
