<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\ClinicalStaff;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class FollowUpScheduleService
{
    public const TYPE_STENT_REMOVAL = 'stent_removal';
    public const TYPE_REVIEW = 'review';
    public const TYPE_SUTURE_REMOVAL = 'suture_removal';

    public const TYPE_LABELS = [
        self::TYPE_STENT_REMOVAL => 'Stent Removal',
        self::TYPE_REVIEW => 'Review / Follow-Up',
        self::TYPE_SUTURE_REMOVAL => 'Suture Removal',
    ];

    private const WORD_NUMBERS = [
        'one' => 1,
        'two' => 2,
        'three' => 3,
        'four' => 4,
        'five' => 5,
        'six' => 6,
        'seven' => 7,
        'eight' => 8,
        'nine' => 9,
        'ten' => 10,
        'eleven' => 11,
        'twelve' => 12,
        'fourteen' => 14,
        'fifteen' => 15,
        'twenty' => 20,
        'thirty' => 30,
    ];

    /**
     * Build complete calendar & weekly doctor-wise schedule payload for UI and exports.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildCalendarData(array $filters = []): array
    {
        $timezone = config('app.timezone', 'Asia/Kolkata');
        $today = Carbon::now($timezone)->startOfDay();
        $todayIso = $today->format('Y-m-d');

        $view = ($filters['view'] ?? 'month') === 'week' ? 'week' : 'month';

        $rawWeek = trim((string) ($filters['week'] ?? ''));
        $rawMonth = trim((string) ($filters['month'] ?? ''));

        $parsedWeek = $this->parseWeekStart($rawWeek, $timezone);
        $parsedMonth = $this->parseMonthStart($rawMonth, $timezone);

        if ($parsedMonth) {
            $monthStart = $parsedMonth;
        } elseif ($parsedWeek) {
            $monthStart = $parsedWeek->copy()->startOfMonth();
        } else {
            $monthStart = $today->copy()->startOfMonth();
        }
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();

        if ($parsedWeek) {
            $weekStart = $parsedWeek;
        } elseif ($monthStart->format('Y-m') === $today->format('Y-m')) {
            $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY);
        } else {
            $weekStart = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
        }
        $weekEnd = $weekStart->copy()->addDays(6);

        $gridStart = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $monthEnd->copy()->endOfWeek(Carbon::SUNDAY);

        $queryStart = $gridStart->lt($weekStart) ? $gridStart->copy() : $weekStart->copy();
        $queryEnd = $gridEnd->gt($weekEnd) ? $gridEnd->copy() : $weekEnd->copy();

        $typeFilter = $this->normalizeTypeFilter((string) ($filters['type'] ?? 'all'));
        $doctorFilter = trim((string) ($filters['doctor'] ?? ''));
        $surgeryTypeFilter = trim((string) ($filters['surgery_type'] ?? ''));
        $searchFilter = trim((string) ($filters['search'] ?? ''));

        $allEvents = $this->collectFilteredEvents($queryStart, $queryEnd, [
            'type' => $typeFilter,
            'doctor' => $doctorFilter,
            'surgery_type' => $surgeryTypeFilter,
            'search' => $searchFilter,
        ], $todayIso);

        $monthStartIso = $monthStart->format('Y-m-d');
        $monthEndIso = $monthEnd->format('Y-m-d');
        $weekStartIso = $weekStart->format('Y-m-d');
        $weekEndIso = $weekEnd->format('Y-m-d');

        $monthEvents = array_values(array_filter(
            $allEvents,
            fn (array $ev) => $ev['scheduled_date'] >= $monthStartIso && $ev['scheduled_date'] <= $monthEndIso
        ));
        $gridEvents = array_values(array_filter(
            $allEvents,
            fn (array $ev) => $ev['scheduled_date'] >= $gridStart->format('Y-m-d') && $ev['scheduled_date'] <= $gridEnd->format('Y-m-d')
        ));
        $weeklyEvents = array_values(array_filter(
            $allEvents,
            fn (array $ev) => $ev['scheduled_date'] >= $weekStartIso && $ev['scheduled_date'] <= $weekEndIso
        ));

        $eventsByDate = [];
        foreach ($allEvents as $ev) {
            $eventsByDate[$ev['scheduled_date']][] = $ev;
        }

        $calendarWeeks = $this->buildCalendarWeeks($gridStart, $gridEnd, $monthStart->format('Y-m'), $todayIso);
        $weekDays = $this->buildWeekDays($weekStart, $monthStart->format('Y-m'), $todayIso);
        $doctorGroups = $this->buildWeeklyDoctorSchedule($weekDays, $weeklyEvents);

        $monthSummary = $this->summarizeEvents($monthEvents);
        $weekSummary = $this->summarizeEvents($weeklyEvents);
        $activeSummary = $view === 'week' ? $weekSummary : $monthSummary;

        return [
            'view' => $view,
            'today' => $todayIso,
            'timezone' => $timezone,
            'monthKey' => $monthStart->format('Y-m'),
            'monthLabel' => $monthStart->format('F Y'),
            'prevMonthKey' => $monthStart->copy()->subMonth()->format('Y-m'),
            'nextMonthKey' => $monthStart->copy()->addMonth()->format('Y-m'),
            'weekStart' => $weekStartIso,
            'weekEnd' => $weekEndIso,
            'weekLabel' => $weekStart->format('d M Y') . ' – ' . $weekEnd->format('d M Y'),
            'weekFilenameSlug' => $weekStart->format('Y-m-d') . '_to_' . $weekEnd->format('Y-m-d'),
            'prevWeekStart' => $weekStart->copy()->subDays(7)->format('Y-m-d'),
            'nextWeekStart' => $weekStart->copy()->addDays(7)->format('Y-m-d'),
            'currentWeekStart' => $today->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'),
            'currentMonthKey' => $today->format('Y-m'),
            'weekDays' => $weekDays,
            'calendarWeeks' => $calendarWeeks,
            'events' => $gridEvents,
            'weeklyEvents' => $weeklyEvents,
            'eventsByDate' => $eventsByDate,
            'doctorGroups' => $doctorGroups,
            'summary' => $activeSummary,
            'monthSummary' => $monthSummary,
            'weekSummary' => $weekSummary,
            'availableDoctors' => $this->getAvailableDoctors(),
            'filters' => [
                'view' => $view,
                'month' => $monthStart->format('Y-m'),
                'week' => $weekStartIso,
                'type' => $typeFilter,
                'doctor' => $doctorFilter,
                'surgery_type' => $surgeryTypeFilter,
                'search' => $searchFilter,
            ],
        ];
    }

    /**
     * Build doctor-wise follow-up schedule payload for a single selected calendar date.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildDailyScheduleData(array $filters = []): array
    {
        $timezone = config('app.timezone', 'Asia/Kolkata');
        $today = Carbon::now($timezone)->startOfDay();
        $todayIso = $today->format('Y-m-d');

        $rawDate = trim((string) ($filters['date'] ?? ''));
        $targetDate = $this->parseDateStrict($rawDate, $timezone) ?? $today->copy();
        $targetDateIso = $targetDate->format('Y-m-d');

        $typeFilter = $this->normalizeTypeFilter((string) ($filters['type'] ?? 'all'));
        $doctorFilter = trim((string) ($filters['doctor'] ?? ''));
        $surgeryTypeFilter = trim((string) ($filters['surgery_type'] ?? ''));
        $searchFilter = trim((string) ($filters['search'] ?? ''));

        $dailyEvents = $this->collectFilteredEvents($targetDate, $targetDate, [
            'type' => $typeFilter,
            'doctor' => $doctorFilter,
            'surgery_type' => $surgeryTypeFilter,
            'search' => $searchFilter,
        ], $todayIso);

        $dayMeta = [
            'date' => $targetDateIso,
            'label' => $targetDate->format('d M'),
            'display' => $targetDate->format('d.m.Y'),
            'dayShort' => $targetDate->format('D'),
            'dayFull' => $targetDate->format('l'),
            'dayNum' => $targetDate->format('d'),
            'isToday' => $targetDateIso === $todayIso,
            'inCurrentMonth' => true,
            'weekend' => $targetDate->isWeekend(),
        ];

        $doctorGroups = $this->buildWeeklyDoctorSchedule([$dayMeta], $dailyEvents);
        $summary = $this->summarizeEvents($dailyEvents);

        return [
            'date' => $targetDateIso,
            'dateDisplay' => $targetDate->format('d.m.Y'),
            'dateLabel' => $targetDate->format('l, d M Y'),
            'dateFilenameSlug' => $targetDateIso,
            'isToday' => $targetDateIso === $todayIso,
            'today' => $todayIso,
            'timezone' => $timezone,
            'day' => $dayMeta,
            'events' => $dailyEvents,
            'doctorGroups' => $doctorGroups,
            'summary' => $summary,
            'filters' => [
                'date' => $targetDateIso,
                'type' => $typeFilter,
                'doctor' => $doctorFilter,
                'surgery_type' => $surgeryTypeFilter,
                'search' => $searchFilter,
            ],
        ];
    }

    protected function normalizeTypeFilter(string $rawType): string
    {
        $type = trim($rawType);
        if (!in_array($type, ['all', self::TYPE_STENT_REMOVAL, self::TYPE_REVIEW, self::TYPE_SUTURE_REMOVAL], true)) {
            return 'all';
        }

        return $type;
    }

    /**
     * Collect, filter, and sort schedule events across the specified date window.
     *
     * @param  array<string, string>  $filters
     * @return array<int, array<string, mixed>>
     */
    protected function collectFilteredEvents(
        Carbon $queryStart,
        Carbon $queryEnd,
        array $filters,
        string $todayIso
    ): array {
        $typeFilter = $this->normalizeTypeFilter((string) ($filters['type'] ?? 'all'));
        $doctorFilter = trim((string) ($filters['doctor'] ?? ''));

        $admissions = $this->fetchCandidateAdmissions($queryStart, $queryEnd, [
            'doctor' => $doctorFilter,
            'surgery_type' => trim((string) ($filters['surgery_type'] ?? '')),
            'search' => trim((string) ($filters['search'] ?? '')),
        ]);

        $startIso = $queryStart->format('Y-m-d');
        $endIso = $queryEnd->format('Y-m-d');
        $events = [];

        foreach ($admissions as $admission) {
            foreach ($this->extractEventsForAdmission($admission, $todayIso) as $event) {
                if ($event['scheduled_date'] < $startIso || $event['scheduled_date'] > $endIso) {
                    continue;
                }
                if ($typeFilter !== 'all' && $event['type'] !== $typeFilter) {
                    continue;
                }
                if ($doctorFilter !== '' && !$this->matchesDoctorFilter($event['doctors'], $admission, $doctorFilter)) {
                    continue;
                }
                $events[] = $event;
            }
        }

        usort($events, [$this, 'compareEvents']);

        return $events;
    }

    /**
     * Collect unique doctor names across active ClinicalStaff and existing Admission records.
     *
     * @return array<int, string>
     */
    public function getAvailableDoctors(): array
    {
        $names = [];

        foreach (ClinicalStaff::cachedActive() as $staff) {
            if (
                $staff->matchesRole('consultant_doctor')
                || $staff->matchesRole('surgeon')
                || $staff->matchesRole('consultant_pediatrician')
            ) {
                $this->pushUniqueDoctorName($names, (string) $staff->name);
            }
        }

        $admissionDoctors = Admission::query()
            ->where('status', '!=', 'superseded')
            ->where(function ($q) {
                $q->whereNull('format')
                    ->orWhere('format', '!=', Admission::FORMAT_CANCELLED);
            })
            ->select(['consultant', 'surgeon'])
            ->get();

        foreach ($admissionDoctors as $row) {
            foreach (['consultant', 'surgeon'] as $col) {
                foreach ($this->splitDoctorField((string) ($row->{$col} ?? '')) as $part) {
                    $this->pushUniqueDoctorName($names, $part);
                }
            }
        }

        $list = array_values($names);
        natcasesort($list);

        return array_values($list);
    }

    /**
     * Extract all schedule events (Stent Removal, Review, Suture Removal) for one admission.
     *
     * @return array<int, array<string, mixed>>
     */
    public function extractEventsForAdmission(Admission $admission, string $todayIso): array
    {
        $timezone = config('app.timezone', 'Asia/Kolkata');
        $events = [];
        $seen = [];

        $combinedText = trim(($admission->follow_up ?? '') . "\n" . ($admission->discharge_advice ?? ''));
        $mentionsSuture = (bool) preg_match('/\b(suture|sutures|stitch|stitches|staple|staples|suture\s+removal)\b/i', $combinedText);

        // 1. Stent Removal schedule (not applicable for medical cases)
        $stentDateIso = null;
        $stentEstimated = false;
        $stentSource = 'Stent removal date';

        if (!$admission->isMedical()) {
            if ($admission->stent_removal_date) {
                $stentDateIso = Carbon::parse($admission->stent_removal_date)->format('Y-m-d');
            } elseif (DischargeSummaryFormatter::hasStent($admission)) {
                $explicitStentLineDate = $this->findExplicitDateInTaggedLines($combinedText, '/\bstent\b/i', $timezone);
                if ($explicitStentLineDate) {
                    $stentDateIso = $explicitStentLineDate;
                    $stentSource = 'Discharge / follow-up stent note';
                } elseif ($admission->discharge_at) {
                    $stentDateIso = Carbon::parse($admission->discharge_at, $timezone)->addDays(30)->format('Y-m-d');
                    $stentEstimated = true;
                    $stentSource = 'Estimated (Discharge + 30 days)';
                }
            }
        }

        if ($stentDateIso !== null) {
            $this->appendEventIfUnique(
                $events,
                $seen,
                $admission,
                self::TYPE_STENT_REMOVAL,
                $stentDateIso,
                $stentEstimated,
                $stentSource,
                $todayIso
            );
        }

        // 2. Suture Removal schedule (and Review if medical/observation case uses the shared date picker)
        $recordedSutureIso = null;
        if ($admission->suture_removal_date) {
            $recordedSutureIso = Carbon::parse($admission->suture_removal_date)->format('Y-m-d');
            if ($admission->isNonSurgical() && !$mentionsSuture) {
                $this->appendEventIfUnique(
                    $events,
                    $seen,
                    $admission,
                    self::TYPE_REVIEW,
                    $recordedSutureIso,
                    false,
                    'Follow-up / Review date',
                    $todayIso
                );
            } else {
                $this->appendEventIfUnique(
                    $events,
                    $seen,
                    $admission,
                    self::TYPE_SUTURE_REMOVAL,
                    $recordedSutureIso,
                    false,
                    'Recorded suture removal date',
                    $todayIso
                );
            }
        }

        // 3. Follow-Up Review & text-derived Suture Removal schedules from follow_up & discharge_advice
        $textEvents = $this->extractFollowUpTextEvents(
            $admission,
            $recordedSutureIso,
            $stentDateIso,
            $timezone
        );

        foreach ($textEvents as $textEvent) {
            $this->appendEventIfUnique(
                $events,
                $seen,
                $admission,
                $textEvent['type'],
                $textEvent['date'],
                $textEvent['estimated'],
                $textEvent['source'],
                $todayIso
            );
        }

        return $events;
    }

    /**
     * Pre-filter candidate admissions using indexed date/status columns where possible.
     *
     * @param  array{doctor?: string, surgery_type?: string, search?: string}  $filters
     */
    protected function fetchCandidateAdmissions(Carbon $rangeStart, Carbon $rangeEnd, array $filters): Collection
    {
        $startStr = $rangeStart->format('Y-m-d');
        $endStr = $rangeEnd->format('Y-m-d');
        $dischargeLookbackStart = $rangeStart->copy()->subDays(45)->startOfDay()->format('Y-m-d H:i:s');
        $dischargeLookbackEnd = $rangeEnd->copy()->endOfDay()->format('Y-m-d H:i:s');

        $query = Admission::query()
            ->select([
                'id', 'patient_name', 'attender_name', 'attender_relation',
                'uhid', 'ip_no', 'mrd_no', 'age', 'sex', 'contact',
                'admission_at', 'procedure_at', 'discharge_at',
                'consultant', 'surgeon', 'department', 'ward_room_no',
                'diagnosis', 'procedure_name', 'procedure_done',
                'procedure_note', 'findings', 'drain',
                'follow_up', 'discharge_advice', 'post_surgery_diet', 'post_surgery_activity',
                'stent_removal_date', 'suture_removal_date',
                'format', 'surgery_type', 'status',
            ])
            ->where('status', '!=', 'superseded')
            ->where(function ($q) {
                $q->whereNull('format')
                    ->orWhere('format', '!=', Admission::FORMAT_CANCELLED);
            })
            ->where(function ($q) use ($startStr, $endStr, $dischargeLookbackStart, $dischargeLookbackEnd) {
                $q->whereBetween('stent_removal_date', [$startStr, $endStr])
                    ->orWhereBetween('suture_removal_date', [$startStr, $endStr])
                    ->orWhereRaw("TRIM(COALESCE(follow_up, '')) <> ''")
                    ->orWhereRaw("TRIM(COALESCE(discharge_advice, '')) <> ''")
                    ->orWhereBetween('discharge_at', [$dischargeLookbackStart, $dischargeLookbackEnd]);
            });

        if (!empty($filters['surgery_type'])) {
            $query->where('surgery_type', $filters['surgery_type']);
        }

        if (!empty($filters['doctor'])) {
            $doc = $filters['doctor'];
            $query->where(function ($q) use ($doc) {
                $q->where('consultant', 'like', "%{$doc}%")
                    ->orWhere('surgeon', 'like', "%{$doc}%");
            });
        }

        if (!empty($filters['search'])) {
            $query->filterSearch($filters['search'], true);
        }

        return $query->orderBy('patient_name')->get();
    }

    /**
     * Parse follow_up & discharge_advice lines into review or suture_removal dates.
     *
     * @return array<int, array{type: string, date: string, estimated: bool, source: string}>
     */
    protected function extractFollowUpTextEvents(
        Admission $admission,
        ?string $recordedSutureIso,
        ?string $stentDateIso,
        string $timezone
    ): array {
        $results = [];
        $lineSources = [
            ['text' => (string) ($admission->follow_up ?? ''), 'isFollowUpField' => true],
            ['text' => (string) ($admission->discharge_advice ?? ''), 'isFollowUpField' => false],
        ];

        $dischargeBase = $admission->discharge_at
            ? Carbon::parse($admission->discharge_at, $timezone)->startOfDay()
            : null;

        foreach ($lineSources as $block) {
            if (trim($block['text']) === '') {
                continue;
            }

            $lines = preg_split('/\r\n|\r|\n/', trim($block['text'])) ?: [];
            foreach ($lines as $rawLine) {
                $line = trim($rawLine, " \t\n\r\0\x0B*•-");
                if ($line === '' || preg_match('/^\s*[\x{0B80}-\x{0BFF}]/u', $line)) {
                    continue;
                }

                // Skip breast feeding duration phrases ("Exclusive breast feeding for 6 months")
                if (preg_match('/breast\s*feeding|feeding\s+for/i', $line)) {
                    continue;
                }

                // Stent lines are handled by the stent extraction branch
                if (preg_match('/\bstent\b/i', $line)) {
                    continue;
                }

                $isSutureLine = (bool) preg_match('/\b(suture|sutures|stitch|stitches|staple|staples|suture\s+removal)\b/i', $line);
                $isReviewLine = $block['isFollowUpField']
                    || (bool) preg_match('/\b(review|follow[\s\-]?up|opd|revisit|check[\s\-]?up|post[\s\-]?op)\b/i', $line);

                if (!$isSutureLine && !$isReviewLine) {
                    continue;
                }

                $explicitDate = $this->parseExplicitDate($line, $timezone);
                $relativeDate = (!$explicitDate && $dischargeBase && !preg_match('/\bSOS\b|as\s+needed/i', $line))
                    ? $this->parseRelativeDate($line, $dischargeBase)
                    : null;

                $resolved = $explicitDate ?? $relativeDate;
                if (!$resolved) {
                    continue;
                }

                $resolvedIso = $resolved->format('Y-m-d');
                $isEstimated = $explicitDate === null;

                if ($isSutureLine) {
                    // Do not duplicate when the exact suture_removal_date column already covers sutures
                    if ($recordedSutureIso !== null) {
                        continue;
                    }
                    $results[] = [
                        'type' => self::TYPE_SUTURE_REMOVAL,
                        'date' => $resolvedIso,
                        'estimated' => $isEstimated,
                        'source' => $isEstimated ? 'Follow-up note interval' : 'Follow-up note date',
                    ];
                    continue;
                }

                // Avoid duplicating an explicit review date on the exact same day already tracked under suture_removal or stent_removal
                if ($resolvedIso === $recordedSutureIso || $resolvedIso === $stentDateIso) {
                    continue;
                }

                $results[] = [
                    'type' => self::TYPE_REVIEW,
                    'date' => $resolvedIso,
                    'estimated' => $isEstimated,
                    'source' => $isEstimated ? 'Follow-up review interval' : 'Follow-up review date',
                ];
            }
        }

        return $results;
    }

    protected function appendEventIfUnique(
        array &$events,
        array &$seen,
        Admission $admission,
        string $type,
        string $dateIso,
        bool $isEstimated,
        string $sourceNote,
        string $todayIso
    ): void {
        $dedupeKey = "{$admission->id}|{$type}|{$dateIso}";
        if (isset($seen[$dedupeKey])) {
            return;
        }
        $seen[$dedupeKey] = true;

        $doctors = $this->resolveDoctors($admission);
        $doctorName = $doctors[0];
        $dateCarbon = Carbon::parse($dateIso);

        $events[] = [
            'id' => "{$admission->id}_{$type}_{$dateIso}",
            'admission_id' => $admission->id,
            'type' => $type,
            'type_label' => self::TYPE_LABELS[$type] ?? ucfirst(str_replace('_', ' ', $type)),
            'scheduled_date' => $dateIso,
            'scheduled_date_display' => $dateCarbon->format('d.m.Y'),
            'day_short' => $dateCarbon->format('D'),
            'day_full' => $dateCarbon->format('l'),
            'is_estimated' => $isEstimated,
            'is_overdue' => $dateIso < $todayIso,
            'is_today' => $dateIso === $todayIso,
            'source_note' => $sourceNote,
            'patient_name' => (string) $admission->patient_name,
            'uhid' => (string) ($admission->uhid ?? ''),
            'ip_no' => (string) ($admission->ip_no ?? ''),
            'mrd_no' => (string) $admission->resolved_mrd_no,
            'age' => $admission->age ? (string) $admission->age : null,
            'sex' => $admission->sex ? (string) $admission->sex : null,
            'contact' => $admission->contact ? (string) $admission->contact : null,
            'attender_name' => $admission->attender_name ? (string) $admission->attender_name : null,
            'attender_relation' => $admission->attender_relation ? (string) $admission->attender_relation : null,
            'doctor_name' => $doctorName,
            'doctors' => $doctors,
            'department' => $admission->department ? (string) $admission->department : null,
            'procedure_done' => trim((string) ($admission->procedure_done ?: $admission->procedure_name)) ?: null,
            'diagnosis' => trim((string) ($admission->diagnosis ?? '')) ?: null,
            'discharge_at' => $admission->discharge_at ? Carbon::parse($admission->discharge_at)->format('d.m.Y') : null,
            'follow_up' => trim((string) ($admission->follow_up ?? '')) ?: null,
            'discharge_advice' => trim((string) ($admission->discharge_advice ?? '')) ?: null,
            'stent_removal_date' => $admission->stent_removal_date ? Carbon::parse($admission->stent_removal_date)->format('d.m.Y') : null,
            'suture_removal_date' => $admission->suture_removal_date ? Carbon::parse($admission->suture_removal_date)->format('d.m.Y') : null,
            'surgery_type' => (string) ($admission->surgery_type ?? ''),
            'format' => (string) ($admission->format ?? ''),
            'status' => (string) ($admission->status ?? ''),
        ];
    }

    /**
     * Build doctor-wise weekly breakdown for the selected 7-day Monday..Sunday range.
     *
     * @param  array<int, array<string, mixed>>  $weekDays
     * @param  array<int, array<string, mixed>>  $weeklyEvents
     * @return array<int, array<string, mixed>>
     */
    protected function buildWeeklyDoctorSchedule(array $weekDays, array $weeklyEvents): array
    {
        $groups = [];
        $dayDates = array_column($weekDays, 'date');

        foreach ($weeklyEvents as $ev) {
            $doctorName = trim((string) ($ev['doctor_name'] ?? '')) ?: 'Unassigned / General OPD';
            $key = mb_strtolower(preg_replace('/\s+/', ' ', $doctorName) ?: $doctorName);

            if (!isset($groups[$key])) {
                $dailyMap = [];
                $dailyCounts = [];
                foreach ($dayDates as $d) {
                    $dailyMap[$d] = [];
                    $dailyCounts[$d] = [
                        'total' => 0,
                        self::TYPE_STENT_REMOVAL => 0,
                        self::TYPE_REVIEW => 0,
                        self::TYPE_SUTURE_REMOVAL => 0,
                    ];
                }

                $groups[$key] = [
                    'doctor_name' => $doctorName,
                    'department' => $ev['department'] ?: null,
                    'total_count' => 0,
                    'counts' => [
                        self::TYPE_STENT_REMOVAL => 0,
                        self::TYPE_REVIEW => 0,
                        self::TYPE_SUTURE_REMOVAL => 0,
                        'overdue' => 0,
                        'today' => 0,
                    ],
                    'daily_counts' => $dailyCounts,
                    'days' => $dailyMap,
                    'events' => [],
                ];
            }

            if (empty($groups[$key]['department']) && !empty($ev['department'])) {
                $groups[$key]['department'] = $ev['department'];
            }

            $date = $ev['scheduled_date'];
            $type = $ev['type'];

            $groups[$key]['total_count']++;
            if (isset($groups[$key]['counts'][$type])) {
                $groups[$key]['counts'][$type]++;
            }
            if (!empty($ev['is_overdue'])) {
                $groups[$key]['counts']['overdue']++;
            }
            if (!empty($ev['is_today'])) {
                $groups[$key]['counts']['today']++;
            }

            if (isset($groups[$key]['days'][$date])) {
                $groups[$key]['days'][$date][] = $ev;
                $groups[$key]['daily_counts'][$date]['total']++;
                if (isset($groups[$key]['daily_counts'][$date][$type])) {
                    $groups[$key]['daily_counts'][$date][$type]++;
                }
            }

            $groups[$key]['events'][] = $ev;
        }

        $result = array_values($groups);
        usort($result, function (array $a, array $b) {
            if ($a['doctor_name'] === 'Unassigned / General OPD') {
                return 1;
            }
            if ($b['doctor_name'] === 'Unassigned / General OPD') {
                return -1;
            }
            return strcasecmp($a['doctor_name'], $b['doctor_name']);
        });

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     * @return array<string, int>
     */
    protected function summarizeEvents(array $events): array
    {
        $stent = 0;
        $review = 0;
        $suture = 0;
        $overdue = 0;
        $today = 0;
        $doctors = [];

        foreach ($events as $ev) {
            if ($ev['type'] === self::TYPE_STENT_REMOVAL) {
                $stent++;
            } elseif ($ev['type'] === self::TYPE_REVIEW) {
                $review++;
            } elseif ($ev['type'] === self::TYPE_SUTURE_REMOVAL) {
                $suture++;
            }
            if (!empty($ev['is_overdue'])) {
                $overdue++;
            }
            if (!empty($ev['is_today'])) {
                $today++;
            }
            $docKey = mb_strtolower(trim((string) ($ev['doctor_name'] ?? '')));
            if ($docKey !== '') {
                $doctors[$docKey] = true;
            }
        }

        return [
            'total' => count($events),
            self::TYPE_STENT_REMOVAL => $stent,
            self::TYPE_REVIEW => $review,
            self::TYPE_SUTURE_REMOVAL => $suture,
            'overdue' => $overdue,
            'today' => $today,
            'doctors_count' => count($doctors),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildWeekDays(Carbon $weekStart, string $activeMonthKey, string $todayIso): array
    {
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $weekStart->copy()->addDays($i);
            $iso = $d->format('Y-m-d');
            $days[] = [
                'date' => $iso,
                'label' => $d->format('d M'),
                'display' => $d->format('d.m.Y'),
                'dayShort' => $d->format('D'),
                'dayFull' => $d->format('l'),
                'dayNum' => $d->format('d'),
                'isToday' => $iso === $todayIso,
                'inCurrentMonth' => $d->format('Y-m') === $activeMonthKey,
                'weekend' => $d->isWeekend(),
            ];
        }

        return $days;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildCalendarWeeks(Carbon $gridStart, Carbon $gridEnd, string $activeMonthKey, string $todayIso): array
    {
        $weeks = [];
        $cursor = $gridStart->copy();

        while ($cursor->lte($gridEnd)) {
            $weekStart = $cursor->copy();
            $weekEnd = $cursor->copy()->addDays(6);
            $days = $this->buildWeekDays($weekStart, $activeMonthKey, $todayIso);

            $weeks[] = [
                'weekStart' => $weekStart->format('Y-m-d'),
                'weekEnd' => $weekEnd->format('Y-m-d'),
                'weekLabel' => $weekStart->format('d M') . ' – ' . $weekEnd->format('d M Y'),
                'days' => $days,
            ];

            $cursor->addDays(7);
        }

        return $weeks;
    }

    /**
     * @return array<int, string>
     */
    protected function resolveDoctors(Admission $admission): array
    {
        $doctors = $this->splitDoctorField((string) ($admission->consultant ?? ''));
        if (empty($doctors)) {
            $doctors = $this->splitDoctorField((string) ($admission->surgeon ?? ''));
        }

        return !empty($doctors) ? $doctors : ['Unassigned / General OPD'];
    }

    /**
     * @return array<int, string>
     */
    protected function splitDoctorField(string $value): array
    {
        $parts = preg_split('/[;\r\n|]+/', $value) ?: [];
        $cleaned = [];
        foreach ($parts as $part) {
            $normalized = trim((string) preg_replace('/\s+/', ' ', $part));
            if ($normalized !== '') {
                $cleaned[] = $normalized;
            }
        }

        return array_values(array_unique($cleaned));
    }

    protected function pushUniqueDoctorName(array &$bucket, string $name): void
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $name));
        if ($clean === '') {
            return;
        }
        $key = mb_strtolower($clean);
        if (!isset($bucket[$key])) {
            $bucket[$key] = $clean;
        }
    }

    protected function matchesDoctorFilter(array $doctors, Admission $admission, string $filter): bool
    {
        $needle = mb_strtolower(trim($filter));
        if ($needle === '') {
            return true;
        }

        foreach ($doctors as $doc) {
            if (str_contains(mb_strtolower($doc), $needle)) {
                return true;
            }
        }

        $surgeon = mb_strtolower((string) ($admission->surgeon ?? ''));
        $consultant = mb_strtolower((string) ($admission->consultant ?? ''));

        return str_contains($surgeon, $needle) || str_contains($consultant, $needle);
    }

    protected function findExplicitDateInTaggedLines(string $text, string $tagPattern, string $timezone): ?string
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($text)) ?: [];
        foreach ($lines as $line) {
            if (preg_match($tagPattern, $line)) {
                $date = $this->parseExplicitDate($line, $timezone);
                if ($date) {
                    return $date->format('Y-m-d');
                }
            }
        }

        return null;
    }

    protected function parseExplicitDate(string $text, string $timezone): ?Carbon
    {
        if (preg_match('/\b(\d{4})-(\d{1,2})-(\d{1,2})\b/', $text, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
            if ($y >= 2020 && $y <= 2040 && checkdate($mo, $d, $y)) {
                return Carbon::create($y, $mo, $d, 0, 0, 0, $timezone);
            }
        }

        if (preg_match('/\b(\d{1,2})[\/\.\-](\d{1,2})[\/\.\-](\d{2,4})\b/', $text, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = strlen($m[3]) === 2 ? (2000 + (int) $m[3]) : (int) $m[3];
            if ($y >= 2020 && $y <= 2040 && checkdate($mo, $d, $y)) {
                return Carbon::create($y, $mo, $d, 0, 0, 0, $timezone);
            }
        }

        return null;
    }

    protected function parseRelativeDate(string $text, Carbon $baseDate): ?Carbon
    {
        if (!preg_match(
            '/(?:after|in)\s+(?:about\s+)?(\d+|' . implode('|', array_keys(self::WORD_NUMBERS)) . ')\s*(day|days|week|weeks|wk|wks|month|months)\b/i',
            $text,
            $m
        )) {
            return null;
        }

        $rawQty = strtolower($m[1]);
        $qty = is_numeric($rawQty) ? (int) $rawQty : (self::WORD_NUMBERS[$rawQty] ?? 0);
        if ($qty <= 0 || $qty > 365) {
            return null;
        }

        $unit = strtolower($m[2]);
        $target = $baseDate->copy();

        if (str_starts_with($unit, 'day')) {
            return $target->addDays($qty);
        }
        if (str_starts_with($unit, 'w')) {
            return $target->addDays($qty * 7);
        }
        if (str_starts_with($unit, 'month')) {
            return $target->addMonthsNoOverflow($qty);
        }

        return null;
    }

    protected function parseDateStrict(string $rawDate, string $timezone): ?Carbon
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $rawDate, $timezone)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function parseWeekStart(string $rawWeek, string $timezone): ?Carbon
    {
        $parsed = $this->parseDateStrict($rawWeek, $timezone);
        return $parsed?->startOfWeek(Carbon::MONDAY);
    }

    protected function parseMonthStart(string $rawMonth, string $timezone): ?Carbon
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $rawMonth)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m', $rawMonth, $timezone)->startOfMonth()->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function compareEvents(array $a, array $b): int
    {
        $dateCmp = strcmp($a['scheduled_date'], $b['scheduled_date']);
        if ($dateCmp !== 0) {
            return $dateCmp;
        }

        $order = [
            self::TYPE_STENT_REMOVAL => 1,
            self::TYPE_SUTURE_REMOVAL => 2,
            self::TYPE_REVIEW => 3,
        ];
        $typeCmp = ($order[$a['type']] ?? 9) <=> ($order[$b['type']] ?? 9);
        if ($typeCmp !== 0) {
            return $typeCmp;
        }

        $docCmp = strcasecmp($a['doctor_name'], $b['doctor_name']);
        if ($docCmp !== 0) {
            return $docCmp;
        }

        return strcasecmp($a['patient_name'], $b['patient_name']);
    }
}
