<?php

namespace App\Models;

use App\Support\AdmissionInputNormalizer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

class Admission extends Model
{
    public const FORMAT_GENERAL = 'general';
    public const FORMAT_CMCHISTN = 'cmchistn';
    public const FORMAT_PRIVATE = 'private';
    public const FORMAT_EMPLOYEE = 'employee';
    public const FORMAT_AT_REQUEST = 'discharge_at_request';
    public const FORMAT_CANCELLED = 'cancelled';

    /**
     * Supported Discharge Summary formats.
     *
     * @var array<int, string>
     */
    public const FORMATS = [
        self::FORMAT_GENERAL,
        self::FORMAT_CMCHISTN,
        self::FORMAT_PRIVATE,
        self::FORMAT_EMPLOYEE,
        self::FORMAT_AT_REQUEST,
        self::FORMAT_CANCELLED,
    ];

    public const WORKFLOW_DELIVERY = 'delivery';
    public const WORKFLOW_SURGICAL = 'other';
    public const WORKFLOW_UROLOGY = 'urology';
    public const WORKFLOW_MEDICAL = 'medical';
    public const WORKFLOW_OBSERVATION = 'observation';

    /**
     * Workflow values considered surgical cases in reports and forms.
     *
     * @var array<int, string>
     */
    public const SURGICAL_WORKFLOWS = [
        self::WORKFLOW_SURGICAL,
        self::WORKFLOW_UROLOGY,
    ];

    /**
     * Supported Surgery / Clinical Workflow options.
     *
     * @var array<int, string>
     */
    public const WORKFLOWS = [
        self::WORKFLOW_DELIVERY,
        self::WORKFLOW_SURGICAL,
        self::WORKFLOW_UROLOGY,
        self::WORKFLOW_MEDICAL,
        self::WORKFLOW_OBSERVATION,
    ];

    protected $fillable = [
        'patient_name', 'attender_name', 'attender_relation', 'uhid', 'ip_no', 'picme_no', 'vhn_name', 'phc', 'age', 'sex', 'address', 'address_line1', 'address_line2', 'address_line3', 'contact',
        'admission_at', 'procedure_at', 'discharge_at', 'consultant',
        'department', 'diagnosis', 'format', 'surgery_type', 'clinical_history',
        'examination', 'investigations', 'vital_bp', 'vital_pulse', 'vital_spo2', 'treatment_course', 'discharge_condition',
        'discharge_bp', 'discharge_pulse', 'discharge_spo2',
        'medication_orders', 'discharge_advice', 'post_surgery_diet', 'post_surgery_activity', 'follow_up', 'suture_removal_date',
        'procedure_name', 'procedure_done', 'icd_code', 'surgeon', 'assisted_surgeon', 'pediatrician_name', 'anaesthetist', 'assisted_anaesthetist', 'assistant', 'assisted_by', 'staff_nurse', 'ot_technician', 'anaesthesia_type',
        'procedure_note', 'incision', 'findings', 'complications', 'blood_loss_ml',
        'specimen', 'drain', 'postoperative_orders', 'post_operative_diagnosis', 'stent_removal_date', 'mrd_no', 'payment_mode',
        'insurance_type', 'insurance_company', 'policy_number', 'pre_auth_no',
        'pre_auth_status', 'approved_amount', 'policy_holder_name',
        'policy_holder_relation', 'policy_validity',
        'handover_name', 'floor_incharge_name', 'mrd_incharge_name', 'status',
        'rejection_reason', 'reprint_reason',
        'created_by', 'approved_by', 'approved_at', 'submitted_for_review_at'
    ];

    protected $casts = [
        'admission_at' => 'datetime:Y-m-d\TH:i:s',
        'procedure_at' => 'datetime:Y-m-d\TH:i:s',
        'discharge_at' => 'datetime:Y-m-d\TH:i:s',
        'approved_at' => 'datetime',
        'submitted_for_review_at' => 'datetime',
        'policy_validity' => 'date:Y-m-d',
        'stent_removal_date' => 'date:Y-m-d',
        'suture_removal_date' => 'date:Y-m-d',
        'birth_details' => 'array',
        'blood_loss_ml' => 'decimal:2',
        'approved_amount' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function ($admission) {
            foreach (AdmissionInputNormalizer::UPPERCASE_FIELDS as $field) {
                if ($admission->$field !== null) {
                    $admission->$field = AdmissionInputNormalizer::toUpper((string) $admission->$field);
                }
            }

            if ($admission->contact !== null) {
                $admission->contact = AdmissionInputNormalizer::digitsOnly((string) $admission->contact);
            }

            if (!empty($admission->address_line1) || !empty($admission->address_line2) || !empty($admission->address_line3)) {
                $admission->address = implode(', ', array_filter([
                    $admission->address_line1,
                    $admission->address_line2,
                    $admission->address_line3,
                ]));
            } elseif (!empty($admission->address) && empty($admission->address_line1)) {
                $admission->address_line1 = $admission->address;
            }

            // Default MRD File Number format is MRD-{IP No}
            if (empty($admission->mrd_no) && !empty($admission->ip_no)) {
                $admission->mrd_no = self::defaultMrdNo($admission->ip_no);
            }

            // Keep procedure_done and procedure_name synchronized if one is empty
            if (empty($admission->procedure_done) && !empty($admission->procedure_name)) {
                $admission->procedure_done = $admission->procedure_name;
            } elseif (empty($admission->procedure_name) && !empty($admission->procedure_done)) {
                $admission->procedure_name = $admission->procedure_done;
            }
        });
    }

    /**
     * Restrict queries to lightweight columns needed for list tables and dashboards.
     */
    public function scopeSummaryColumns(Builder $query): Builder
    {
        return $query->select([
            'id',
            'patient_name',
            'uhid',
            'ip_no',
            'mrd_no',
            'age',
            'sex',
            'format',
            'surgery_type',
            'diagnosis',
            'procedure_name',
            'procedure_done',
            'status',
            'admission_at',
            'procedure_at',
            'discharge_at',
            'rejection_reason',
            'consultant',
            'department',
            'ward_room_no',
        ]);
    }

    /**
     * Apply search filtering across key patient identifiers and optionally clinical metadata.
     */
    public function scopeFilterSearch(Builder $query, ?string $search, bool $includeConsultant = false): Builder
    {
        $term = trim((string) $search);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term, $includeConsultant) {
            $like = "%{$term}%";
            $q->where('patient_name', 'like', $like)
                ->orWhere('uhid', 'like', $like)
                ->orWhere('ip_no', 'like', $like)
                ->orWhere('mrd_no', 'like', $like);

            if ($includeConsultant) {
                $q->orWhere('consultant', 'like', $like)
                    ->orWhere('department', 'like', $like)
                    ->orWhere('ward_room_no', 'like', $like)
                    ->orWhere('diagnosis', 'like', $like);
            }
        });
    }

    /**
     * Apply shared Admissions directory filters across listing views and clinical exports.
     */
    public function scopeApplyDirectoryFilters(Builder $query, Request $request): Builder
    {
        $query->filterSearch($request->input('search'), true);

        if ($status = $request->input('status')) {
            if ($status === 'in_admission') {
                $query->whereNull('discharge_at')
                    ->where(function (Builder $q) {
                        $q->whereNull('format')
                            ->orWhere('format', '!=', self::FORMAT_CANCELLED);
                    });
            } elseif ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($format = $request->input('format')) {
            if ($format !== 'all') {
                $query->where('format', $format);
            }
        }

        if ($surgeryType = $request->input('surgery_type')) {
            if ($surgeryType !== 'all') {
                $query->where('surgery_type', $surgeryType);
            }
        }

        if ($consultant = $request->input('consultant')) {
            if ($consultant !== 'all') {
                $query->where('consultant', $consultant);
            }
        }

        if ($dateFrom = $request->input('date_from')) {
            $dateFromStr = trim((string) $dateFrom);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFromStr)) {
                $query->where('admission_at', '>=', "{$dateFromStr} 00:00:00");
            } else {
                $query->whereDate('admission_at', '>=', $dateFromStr);
            }
        }

        if ($dateTo = $request->input('date_to')) {
            $dateToStr = trim((string) $dateTo);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateToStr)) {
                $query->where('admission_at', '<=', "{$dateToStr} 23:59:59");
            } else {
                $query->whereDate('admission_at', '<=', $dateToStr);
            }
        }

        return $query;
    }

    /**
     * Resolve admission_at date bounds for Dashboard (default current month) or Archive.
     *
     * @return array{date_from: ?string, date_to: ?string, all_dates: bool}
     */
    private static function resolveDirectoryDateBounds(Request $request, bool $defaultCurrentMonth): array
    {
        $timezone = (string) (config('app.timezone') ?: 'Asia/Kolkata');
        $resolvedFrom = $request->input('date_from');
        $resolvedTo = $request->input('date_to');
        $allDates = false;

        if ($defaultCurrentMonth) {
            if ($request->boolean('all_dates')) {
                $resolvedFrom = null;
                $resolvedTo = null;
                $allDates = true;
            } elseif ($request->exists('date_from') || $request->exists('date_to')) {
                $rawFrom = trim((string) $request->input('date_from', ''));
                $rawTo = trim((string) $request->input('date_to', ''));
                if ($rawFrom === '' && $rawTo === '') {
                    $resolvedFrom = null;
                    $resolvedTo = null;
                    $allDates = true;
                } else {
                    $resolvedFrom = $rawFrom !== '' ? $rawFrom : null;
                    $resolvedTo = $rawTo !== '' ? $rawTo : null;
                }
            } else {
                $requestedMonth = trim((string) $request->input('month', ''));
                $anchor = ($requestedMonth !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requestedMonth))
                    ? Carbon::createFromFormat('Y-m', $requestedMonth, $timezone)->startOfMonth()
                    : Carbon::now($timezone)->startOfMonth();

                $resolvedFrom = $anchor->toDateString();
                $resolvedTo = $anchor->copy()->endOfMonth()->toDateString();
            }
        }

        return [
            'date_from' => $resolvedFrom ? trim((string) $resolvedFrom) : null,
            'date_to' => $resolvedTo ? trim((string) $resolvedTo) : null,
            'all_dates' => $allDates,
        ];
    }

    /**
     * Lightweight rows payload for instant client-side real-time search/filter/sort/paging
     * without HTTP requests on every keystroke.
     *
     * @return array<string, mixed>
     */
    public static function buildDirectoryRowsPayload(
        Request $request,
        bool $defaultCurrentMonth = false,
        int $maxRows = 2000
    ): array {
        $bounds = static::resolveDirectoryDateBounds($request, $defaultCurrentMonth);
        $resolvedFrom = $bounds['date_from'];
        $resolvedTo = $bounds['date_to'];
        $allDates = $bounds['all_dates'];

        $query = static::query()
            ->summaryColumns()
            ->with('newborns:id,admission_id');

        if ($resolvedFrom) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $resolvedFrom)) {
                $query->where('admission_at', '>=', "{$resolvedFrom} 00:00:00");
            } else {
                $query->whereDate('admission_at', '>=', $resolvedFrom);
            }
        }
        if ($resolvedTo) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $resolvedTo)) {
                $query->where('admission_at', '<=', "{$resolvedTo} 23:59:59");
            } else {
                $query->whereDate('admission_at', '<=', $resolvedTo);
            }
        }

        $total = (clone $query)->count();
        $truncated = $total > $maxRows;

        $rows = $truncated
            ? []
            : $query->orderByDesc('id')->get();

        return [
            'rows' => $rows,
            'total' => $total,
            'truncated' => $truncated,
            'date_from' => $resolvedFrom ?: '',
            'date_to' => $resolvedTo ?: '',
            'all_dates' => $allDates,
        ];
    }

    /**
     * Shared status counts + filtered directory pagination for Dashboard and Archive datatables.
     *
     * @return array{counts: array<string, int>, admissions: \Illuminate\Contracts\Pagination\LengthAwarePaginator, filters: array<string, mixed>}
     */
    public static function buildDirectoryListing(
        Request $request,
        int $defaultPerPage = 50,
        bool $defaultCurrentMonth = false
    ): array {
        $bounds = static::resolveDirectoryDateBounds($request, $defaultCurrentMonth);
        $resolvedFrom = $bounds['date_from'];
        $resolvedTo = $bounds['date_to'];
        $allDates = $bounds['all_dates'];

        $applyDateBounds = static function (Builder $builder) use ($resolvedFrom, $resolvedTo): Builder {
            if ($resolvedFrom) {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $resolvedFrom)) {
                    $builder->where('admission_at', '>=', "{$resolvedFrom} 00:00:00");
                } else {
                    $builder->whereDate('admission_at', '>=', $resolvedFrom);
                }
            }
            if ($resolvedTo) {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $resolvedTo)) {
                    $builder->where('admission_at', '<=', "{$resolvedTo} 23:59:59");
                } else {
                    $builder->whereDate('admission_at', '<=', $resolvedTo);
                }
            }

            return $builder;
        };

        $countsBase = static::query();
        if ($defaultCurrentMonth) {
            $applyDateBounds($countsBase);
        }

        $agg = $countsBase
            ->selectRaw("
                COUNT(*) as total_count,
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_count,
                SUM(CASE WHEN status = 'ready_for_review' THEN 1 ELSE 0 END) as ready_for_review_count,
                SUM(CASE WHEN status = 'returned_for_correction' THEN 1 ELSE 0 END) as returned_for_correction_count,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
                SUM(CASE WHEN status = 'generated' THEN 1 ELSE 0 END) as generated_count,
                SUM(CASE WHEN status = 'superseded' THEN 1 ELSE 0 END) as superseded_count,
                SUM(CASE WHEN discharge_at IS NULL AND (format IS NULL OR format != 'cancelled') THEN 1 ELSE 0 END) as in_admission_count
            ")
            ->first();

        $counts = [
            'total' => (int) ($agg->total_count ?? 0),
            'draft' => (int) ($agg->draft_count ?? 0),
            'ready_for_review' => (int) ($agg->ready_for_review_count ?? 0),
            'returned_for_correction' => (int) ($agg->returned_for_correction_count ?? 0),
            'approved' => (int) ($agg->approved_count ?? 0),
            'generated' => (int) ($agg->generated_count ?? 0),
            'superseded' => (int) ($agg->superseded_count ?? 0),
            'in_admission' => (int) ($agg->in_admission_count ?? 0),
        ];

        $query = static::query()
            ->summaryColumns()
            ->with('newborns:id,admission_id')
            ->applyDirectoryFilters($request);

        if ($defaultCurrentMonth && !$allDates && !$request->filled('date_from') && !$request->filled('date_to')) {
            $applyDateBounds($query);
        }

        $allowedSorts = ['id', 'patient_name', 'uhid', 'admission_at', 'discharge_at', 'consultant', 'format', 'status'];
        $sort = (string) $request->input('sort', 'id');
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'id';
        }
        $dir = strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query->orderBy($sort, $dir);
        if ($sort !== 'id') {
            $query->orderByDesc('id');
        }

        $perPage = (int) $request->input('per_page', $defaultPerPage);
        if ($perPage < 5 || $perPage > 250) {
            $perPage = $defaultPerPage;
        }

        $consultantQuery = static::query()
            ->whereNotNull('consultant')
            ->where('consultant', '!=', '');
        if ($defaultCurrentMonth && !$allDates) {
            $applyDateBounds($consultantQuery);
        }
        $consultantOptions = $consultantQuery
            ->distinct()
            ->orderBy('consultant')
            ->pluck('consultant')
            ->map(fn ($v) => trim((string) $v))
            ->filter(fn ($v) => $v !== '')
            ->unique()
            ->values()
            ->all();

        $admissions = $query->paginate($perPage)->withQueryString();
        $filters = $request->only([
            'search',
            'status',
            'format',
            'surgery_type',
            'consultant',
            'month',
        ]);
        $filters['date_from'] = $resolvedFrom ?: '';
        $filters['date_to'] = $resolvedTo ?: '';
        $filters['all_dates'] = $allDates;
        $filters['per_page'] = $perPage;
        $filters['sort'] = $sort;
        $filters['dir'] = $dir;

        return compact('counts', 'admissions', 'filters', 'consultantOptions');
    }

    /**
     * Compute Dashboard summary card counts strictly for a single calendar month
     * (from 1st day 00:00:00 to last day 23:59:59) in the hospital server timezone.
     *
     * @return array<string, mixed>
     */
    public static function buildMonthlyDashboardSummary(?string $monthKey = null): array
    {
        $timezone = (string) (config('app.timezone') ?: 'Asia/Kolkata');
        $now = Carbon::now($timezone);
        $currentMonthKey = $now->format('Y-m');

        $resolvedMonthKey = (is_string($monthKey) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', trim($monthKey)))
            ? trim($monthKey)
            : $currentMonthKey;

        $startOfMonth = Carbon::createFromFormat('Y-m', $resolvedMonthKey, $timezone)->startOfMonth();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();
        $startStr = $startOfMonth->format('Y-m-d H:i:s');
        $endStr = $endOfMonth->format('Y-m-d H:i:s');

        // 1. Total Patients & daily admission breakdown across every day of the selected month
        $monthAdmissionTimestamps = static::query()
            ->whereBetween('admission_at', [$startStr, $endStr])
            ->pluck('admission_at');
        $totalPatients = $monthAdmissionTimestamps->count();

        $daysInMonth = $startOfMonth->daysInMonth;
        $dailyCounts = array_fill(1, $daysInMonth, 0);
        foreach ($monthAdmissionTimestamps as $timestamp) {
            if (!$timestamp) {
                continue;
            }
            $dayNum = Carbon::parse($timestamp, $timezone)->day;
            if (isset($dailyCounts[$dayNum])) {
                $dailyCounts[$dayNum]++;
            }
        }

        $todayStr = $now->toDateString();
        $isCurrentMonth = $resolvedMonthKey === $currentMonthKey;
        $isFutureMonth = $startOfMonth->gt($now->copy()->endOfMonth());
        $dailyAdmissions = [];
        $peakCount = 0;
        $peakDay = null;
        $todayAdmissions = 0;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $dayDate = $startOfMonth->copy()->day($day);
            $dateStr = $dayDate->toDateString();
            $count = (int) $dailyCounts[$day];
            $isToday = $dateStr === $todayStr;
            $isFuture = $dayDate->startOfDay()->gt($now->copy()->startOfDay());

            if ($isToday) {
                $todayAdmissions = $count;
            }

            if ($count > $peakCount) {
                $peakCount = $count;
                $peakDay = [
                    'date' => $dateStr,
                    'day' => $day,
                    'count' => $count,
                ];
            }

            $dailyAdmissions[] = [
                'date' => $dateStr,
                'day' => $day,
                'weekday' => $dayDate->format('D'),
                'count' => $count,
                'isToday' => $isToday,
                'isFuture' => $isFuture,
            ];
        }

        $elapsedDays = $isCurrentMonth
            ? max(1, $now->day)
            : ($isFutureMonth ? 0 : $daysInMonth);
        $dailyAverage = $elapsedDays > 0 ? round($totalPatients / $elapsedDays, 1) : 0.0;

        // 2. Review Pending: currently awaiting approval AND submitted for review in the selected month
        $reviewPending = (int) static::query()
            ->where('status', 'ready_for_review')
            ->where(function (Builder $q) use ($startStr, $endStr) {
                $q->whereBetween('submitted_for_review_at', [$startStr, $endStr])
                    ->orWhere(function (Builder $fallback) use ($startStr, $endStr) {
                        $fallback->whereNull('submitted_for_review_at')
                            ->whereBetween('updated_at', [$startStr, $endStr]);
                    });
            })
            ->count();

        // 3. Approved & Ready: clinically signed/generated packs approved in the selected month
        $approvedReady = (int) static::query()
            ->whereIn('status', ['approved', 'generated'])
            ->where(function (Builder $q) use ($startStr, $endStr) {
                $q->whereBetween('approved_at', [$startStr, $endStr])
                    ->orWhere(function (Builder $fallback) use ($startStr, $endStr) {
                        $fallback->whereNull('approved_at')
                            ->whereBetween('updated_at', [$startStr, $endStr]);
                    });
            })
            ->count();

        // 4. Drafts Inactive: incomplete clinical intake drafts created in the selected month
        $draftsInactive = (int) static::query()
            ->where('status', 'draft')
            ->where(function (Builder $q) use ($startStr, $endStr) {
                $q->whereBetween('created_at', [$startStr, $endStr])
                    ->orWhere(function (Builder $fallback) use ($startStr, $endStr) {
                        $fallback->whereNull('created_at')
                            ->whereBetween('updated_at', [$startStr, $endStr]);
                    });
            })
            ->count();

        return [
            'totalPatients' => $totalPatients,
            'reviewPending' => $reviewPending,
            'approvedReady' => $approvedReady,
            'draftsInactive' => $draftsInactive,
            'month' => $startOfMonth->format('F Y'),
            'shortMonth' => $startOfMonth->format('M Y'),
            'monthKey' => $resolvedMonthKey,
            'currentMonthKey' => $currentMonthKey,
            'isCurrentMonth' => $isCurrentMonth,
            'dailyAdmissions' => $dailyAdmissions,
            'todayAdmissions' => $todayAdmissions,
            'peakDay' => $peakDay,
            'dailyAverage' => $dailyAverage,
            'updatedAt' => $now->toIso8601String(),
            'startOfMonth' => $startStr,
            'endOfMonth' => $endStr,
            'timezone' => $timezone,
            'availableMonths' => static::buildAvailableDashboardMonths($now, $resolvedMonthKey, $timezone),
        ];
    }

    /**
     * Build descending calendar month selector options back to the earliest admission/activity date.
     *
     * @return array<int, array{key: string, label: string, shortLabel: string}>
     */
    private static function buildAvailableDashboardMonths(
        Carbon $now,
        string $resolvedMonthKey,
        string $timezone
    ): array {
        $candidates = array_filter([
            static::query()->min('admission_at'),
            static::query()->min('submitted_for_review_at'),
            static::query()->min('approved_at'),
            static::query()->min('created_at'),
            $now->copy()->subMonths(5)->startOfMonth()->format('Y-m-d H:i:s'),
            $resolvedMonthKey . '-01 00:00:00',
        ]);

        $earliest = $now->copy()->startOfMonth();
        foreach ($candidates as $rawDate) {
            try {
                $parsed = Carbon::parse((string) $rawDate, $timezone)->startOfMonth();
                if ($parsed->lt($earliest)) {
                    $earliest = $parsed;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        $floorCap = $now->copy()->startOfMonth()->subMonths(35);
        if ($earliest->lt($floorCap)) {
            $earliest = $floorCap;
        }

        $cursor = $now->copy()->startOfMonth();
        $months = [];
        while ($cursor->gte($earliest)) {
            $months[] = [
                'key' => $cursor->format('Y-m'),
                'label' => $cursor->format('F Y'),
                'shortLabel' => $cursor->format('M Y'),
            ];
            $cursor->subMonth();
        }

        return $months;
    }

    /**
     * Eager-load document preview/history relations without pulling heavy revision JSON snapshots.
     */
    public function loadDocumentRelations(bool $withNewborns = true): self
    {
        $relations = [
            'approvals.performer:id,name,role',
            'revisions' => fn ($q) => $q->select([
                'id', 'admission_id', 'revision_number', 'approved_by', 'approved_at', 'created_at', 'pdf_storage_path',
            ]),
            'revisions.approver:id,name,role',
            'creator:id,name,role',
            'approver:id,name,role,doctor_reg_no',
        ];

        if ($withNewborns) {
            array_unshift($relations, 'newborns');
        }

        return $this->load($relations);
    }

    public function newborns(): HasMany
    {
        return $this->hasMany(Newborn::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(DocumentApproval::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(DocumentRevision::class)->orderBy('revision_number', 'desc');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isDelivery(): bool
    {
        return $this->surgery_type === 'delivery';
    }

    /**
     * Determine whether an obstetric delivery case is a Natural / Normal Vaginal Delivery
     * rather than a surgical Caesarean section (LSCS) or operative theatre procedure.
     */
    public function isNaturalDelivery(): bool
    {
        if (!$this->isDelivery()) {
            return false;
        }

        $procText = trim(($this->procedure_done ?? '') . ' ' . ($this->procedure_name ?? ''));
        if ($procText === '') {
            return false;
        }

        if (preg_match('/\b(lscs|caesarean|cesarean|c-section|hysterectomy|laparotomy|laparoscop|myomectomy|salpingectomy|oophorectomy|cerclage)\b/i', $procText)) {
            return false;
        }

        return (bool) preg_match('/\b(natural|normal|ftnd|vaginal|nvd|svd|spontaneous|breech|forceps|vacuum|ventouse|labour\s*natural|labor\s*natural)\b/i', $procText);
    }

    public function isMedical(): bool
    {
        return $this->surgery_type === self::WORKFLOW_MEDICAL;
    }

    public function isObservation(): bool
    {
        return $this->surgery_type === self::WORKFLOW_OBSERVATION;
    }

    public function isNonSurgical(): bool
    {
        return in_array($this->surgery_type, [self::WORKFLOW_MEDICAL, self::WORKFLOW_OBSERVATION], true);
    }

    public function isUrology(): bool
    {
        return $this->surgery_type === self::WORKFLOW_UROLOGY;
    }

    public function isSurgical(): bool
    {
        return in_array($this->surgery_type, self::SURGICAL_WORKFLOWS, true);
    }

    public static function workflowDisplayLabel(?string $workflow): string
    {
        return match ($workflow) {
            self::WORKFLOW_DELIVERY => 'Obstetric / Delivery',
            self::WORKFLOW_SURGICAL => 'Surgical',
            self::WORKFLOW_UROLOGY => 'Urology',
            self::WORKFLOW_MEDICAL => 'Medical',
            self::WORKFLOW_OBSERVATION => 'Observation',
            default => '—',
        };
    }

    public static function workflowFallbackProcedureLabel(?self $admission, string $default = '—'): string
    {
        if (!$admission) {
            return $default;
        }

        if ($admission->isMedical()) {
            return 'Medical Management' . ($admission->diagnosis ? ': ' . $admission->diagnosis : '');
        }

        if ($admission->isObservation()) {
            return 'Observation' . ($admission->diagnosis ? ': ' . $admission->diagnosis : '');
        }

        return $default;
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isReadyForReview(): bool
    {
        return $this->status === 'ready_for_review';
    }

    public function isReturned(): bool
    {
        return $this->status === 'returned_for_correction';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isGenerated(): bool
    {
        return $this->status === 'generated';
    }

    public function isSuperseded(): bool
    {
        return $this->status === 'superseded';
    }

    public function canBeEdited(): bool
    {
        return in_array($this->status, ['draft', 'returned_for_correction'], true);
    }

    public function getFormattedTreatmentCourseAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatTreatmentCourse($this->treatment_course);
    }

    public function getFormattedInvestigationsAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatInvestigations($this->investigations, $this);
    }

    public function getFormattedConditionAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatConditionOnDischarge($this->discharge_condition, $this);
    }

    public function getFormattedMedicationsAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatMedications($this->medication_orders);
    }

    public function getFormattedAdviceAndReviewAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatAdviceAndReview($this->discharge_advice, $this->follow_up, $this->discharge_at, $this);
    }

    public function getHasStentAttribute(): bool
    {
        return \App\Services\DischargeSummaryFormatter::hasStent($this);
    }

    public function getStentRemovalNoticeAttribute(): ?string
    {
        $review = $this->formatted_advice_and_review;
        return $review['tamil_note'] ?? ($this->has_stent ? \App\Services\DischargeSummaryFormatter::getStentRemovalNotice($review['review_date'] ?? null) : null);
    }

    public function getFormattedNewbornsAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatNewborns($this);
    }

    public function getFormattedPostoperativeOrdersAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatPostoperativeOrders($this->postoperative_orders);
    }

    /**
     * Resolves official doctor rubber stamp pad impression details for discharge summary footer.
     */
    public function getDoctorStampDetailsAttribute(): ?array
    {
        return $this->getDoctorStampFor($this->consultant ?: $this->surgeon);
    }

    /**
     * Match a doctor string against cached active ClinicalStaff without issuing per-call LIKE queries.
     */
    private function findClinicalStaffForDoctor(string $doctor, bool $requireQualification = false): ?ClinicalStaff
    {
        $clean = preg_replace('/^(?:Dr\.?\s*|Prof\.?\s*|Staff\s+Nurse\s+|Nurse\s+|Sister\s+|Miss\.?\s*|Mr\.?\s*|Mrs\.?\s*)/i', '', $doctor);
        $clean = trim((string) $clean);
        $doctorLower = mb_strtolower($doctor, 'UTF-8');
        $cleanLower = mb_strtolower($clean, 'UTF-8');

        $candidates = ClinicalStaff::cachedActive();
        if ($requireQualification) {
            $candidates = $candidates->filter(fn (ClinicalStaff $s) => !empty(trim((string) $s->qualification)));
        }

        $match = $candidates->first(function (ClinicalStaff $s) use ($doctorLower, $cleanLower) {
            $nameLower = mb_strtolower((string) $s->name, 'UTF-8');
            return ($cleanLower !== '' && str_contains($nameLower, $cleanLower))
                || str_contains($nameLower, $doctorLower);
        });
        if ($match) {
            return $match;
        }

        if ($clean !== '') {
            $skipTokens = ['dr', 'ms', 'mch', 'md', 'da', 'dnb', 'dgo', 'mbbs', 'dm', 'frcs', 'mrcog', 'fcps', 'dch', 'uro', 'gastro', 'paed', 'ent', 'obg', 'o&g', 'gen', 'surg', 'prof'];
            $words = array_values(array_filter(
                preg_split('/[\s\.,\(\)\-]+/', $clean),
                fn ($w) => strlen($w) >= 3 && !in_array(strtolower($w), $skipTokens, true)
            ));
            foreach ($words as $word) {
                $wordLower = mb_strtolower($word, 'UTF-8');
                $match = $candidates->first(fn (ClinicalStaff $s) => str_contains(mb_strtolower((string) $s->name, 'UTF-8'), $wordLower));
                if ($match) {
                    return $match;
                }
            }
        }

        return null;
    }

    /**
     * Resolves official doctor rubber stamp pad impression details for a specific doctor string.
     */
    public function getDoctorStampFor(?string $rawDoctor): ?array
    {
        $rawDoctor = trim((string) $rawDoctor);
        $doctor = trim((string) (preg_split('/[;\r\n|]+/', $rawDoctor)[0] ?? ''));
        if ($doctor === '') {
            return null;
        }

        $staff = $this->findClinicalStaffForDoctor($doctor);

        // Stamp impression for Dr. Ambika matching physical seal
        if (preg_match('/Ambika/i', $doctor)) {
            $regNo = $staff?->doctor_reg_no ?: '80822';
            $regDisplay = str_starts_with($regNo, 'Reg') ? $regNo : 'Reg.No:' . $regNo;
            return [
                'name' => 'DR.K.AMBIKA, MS.,(O&G)',
                'reg_no' => $regDisplay,
                'line1' => 'Consultant Gynaecologist',
                'line2' => 'Infertility Specialist',
                'location' => 'Dharmapuri-636701',
            ];
        }

        // Stamp impression for Dr. Jayaprakash matching hospital seal
        if (preg_match('/Jayaprakash/i', $doctor)) {
            $regNo = $staff?->doctor_reg_no ?: '74950';
            $regDisplay = str_starts_with($regNo, 'Reg') ? $regNo : 'Reg.No:' . $regNo;
            return [
                'name' => 'DR.N.JAYAPRAKASH, MS.,MCh (URO)',
                'reg_no' => $regDisplay,
                'line1' => 'Consultant Urologist & Surgeon',
                'line2' => 'Guru Hospital',
                'location' => 'Dharmapuri-636701',
            ];
        }

        // Generic fallback for any other doctor / medical staff
        $docName = $doctor;
        if (!preg_match('/^Dr\.?/i', $docName)) {
            $docName = 'DR.' . $docName;
        }
        $docName = strtoupper($docName);
        if ($staff && !empty($staff->qualification) && !str_contains(strtolower($docName), strtolower($staff->qualification))) {
            $docName .= ', ' . $staff->qualification;
        }

        $regNo = $staff?->doctor_reg_no ? 'Reg.No:' . $staff->doctor_reg_no : 'Reg.No: —';
        $desig = $staff?->category ? (ClinicalStaff::ROLES[$staff->category] ?? 'Consultant Doctor') : 'Consultant Doctor';
        $dept = $staff?->department ?: ($this->department ?: 'Guru Hospital');

        return [
            'name' => $docName,
            'reg_no' => $regNo,
            'line1' => $desig,
            'line2' => $dept !== $desig ? $dept : null,
            'location' => 'Dharmapuri-636701',
        ];
    }

    /**
     * Resolves consultant / treating doctor name accompanied by their academic qualification / degrees.
     */
    public function getConsultantWithDegreeAttribute(): string
    {
        $rawConsultant = trim((string) ($this->consultant ?: $this->surgeon));
        $consultant = trim((string) (preg_split('/[;\r\n|]+/', $rawConsultant)[0] ?? ''));
        if ($consultant === '') {
            return '—';
        }

        // Return immediately if doctor string already contains common degree abbreviations
        if (preg_match('/(,\s*|\s*\()?(MBBS|M\.B\.B\.S|MS|M\.S|MD|M\.D|MCh|M\.Ch|DGO|D\.G\.O|DNB|D\.N\.B|DA|D\.A|MRCOG|FRCS|DM|D\.M|FCPS|DCH|B\.Sc|GNM)/i', $consultant)) {
            return $consultant;
        }

        $staff = $this->findClinicalStaffForDoctor($consultant, requireQualification: true);

        if ($staff && !empty($staff->qualification)) {
            if (!str_contains(strtolower($consultant), strtolower($staff->qualification))) {
                return $consultant . ', ' . $staff->qualification;
            }
        }

        // Well-known hospital defaults fallback if clinical staff table was empty/unseeded
        if (preg_match('/Jayaprakash/i', $consultant)) {
            return $consultant . ', M.S (Gen Surg), M.Ch (Uro)';
        }
        if (preg_match('/Ambika/i', $consultant)) {
            return $consultant . ', M.S (O&G)';
        }

        return $consultant;
    }

    public function getFormattedSurgicalPastHistoryAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatSurgicalPastHistory($this);
    }

    public function getFormattedSurgicalInvestigationsAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatSurgicalInvestigations($this);
    }

    public function getFormattedSurgicalAdviceAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatSurgicalAdvice($this);
    }

    public function isInsurance(): bool
    {
        return strtolower(trim((string) $this->payment_mode)) === 'insurance';
    }

    /**
     * Determine whether this admission uses the Discharge At Request format.
     */
    public function isDischargeAtRequest(): bool
    {
        return strtolower(trim((string) $this->format)) === self::FORMAT_AT_REQUEST;
    }

    /**
     * Determine whether this admission was cancelled (denied / not willing).
     */
    public function isCancelled(): bool
    {
        return strtolower(trim((string) $this->format)) === self::FORMAT_CANCELLED;
    }

    /**
     * Resolve the main heading rendered on page 1 of the Discharge Summary.
     */
    public function getDischargeSummaryTitleAttribute(): string
    {
        if ($this->isDischargeAtRequest()) {
            return 'DISCHARGE SUMMARY - AT REQUEST';
        }
        if ($this->isCancelled()) {
            return 'DISCHARGE SUMMARY - CANCELLED';
        }

        return 'DISCHARGE SUMMARY';
    }

    /**
     * Resolve a concise human-readable label for a Discharge Summary format code.
     */
    public static function formatDisplayLabel(?string $format): string
    {
        return match (strtolower(trim((string) $format))) {
            self::FORMAT_CMCHISTN => 'CMCHISTN',
            self::FORMAT_PRIVATE => 'Private',
            self::FORMAT_EMPLOYEE => 'Employee',
            self::FORMAT_AT_REQUEST => 'Discharge At Request',
            self::FORMAT_CANCELLED => 'Cancelled',
            default => 'General',
        };
    }

    /**
     * Resolve the scheme subtitle shown under the Discharge Summary header.
     */
    public static function formatSchemeLabel(?string $format): string
    {
        return match (strtolower(trim((string) $format))) {
            self::FORMAT_CMCHISTN => 'CMCHISTN Government Health Insurance Scheme',
            self::FORMAT_PRIVATE => 'Private Insurance / TPA Scheme',
            self::FORMAT_EMPLOYEE => 'Hospital Employee Healthcare Scheme',
            self::FORMAT_AT_REQUEST => 'Patient Requested Discharge Record',
            self::FORMAT_CANCELLED => 'Cancelled / Not Willing Record',
            default => 'General Discharge Record',
        };
    }

    /**
     * Normalized key-value pairs for rendering insurance metadata in summaries & PDFs.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function getInsuranceDetailsListAttribute(): array
    {
        if (!$this->isInsurance() && empty($this->insurance_company) && empty($this->policy_number)) {
            return [];
        }

        $items = [];
        if ($this->insurance_type) {
            $items[] = ['label' => 'Scheme / Category', 'value' => $this->insurance_type];
        }
        if ($this->insurance_company) {
            $items[] = ['label' => 'Insurer / TPA', 'value' => $this->insurance_company];
        }
        if ($this->policy_number) {
            $items[] = ['label' => 'Policy / URN No.', 'value' => $this->policy_number];
        }
        if ($this->pre_auth_no) {
            $items[] = ['label' => 'Pre-Auth / Claim No.', 'value' => $this->pre_auth_no];
        }
        if ($this->pre_auth_status) {
            $items[] = ['label' => 'Pre-Auth Status', 'value' => $this->pre_auth_status];
        }
        if ($this->approved_amount !== null && $this->approved_amount !== '') {
            $items[] = ['label' => 'Approved Amount', 'value' => 'Rs. ' . number_format((float) $this->approved_amount, 2)];
        }
        if ($this->policy_holder_name) {
            $holder = $this->policy_holder_name . ($this->policy_holder_relation ? " ({$this->policy_holder_relation})" : '');
            $items[] = ['label' => 'Policy Holder', 'value' => $holder];
        }
        if ($this->policy_validity) {
            $items[] = ['label' => 'Valid Till', 'value' => $this->policy_validity->format('d.m.Y')];
        }

        return $items;
    }

    public function getPaymentSummaryAttribute(): string
    {
        if (!$this->payment_mode && empty($this->insurance_company) && empty($this->policy_number)) {
            return '—';
        }

        if (!$this->isInsurance() && empty($this->insurance_company) && empty($this->policy_number)) {
            return $this->payment_mode ?: '—';
        }

        $parts = array_filter([
            $this->insurance_type ?: null,
            $this->insurance_company ?: null,
            $this->policy_number ? "Policy/URN: {$this->policy_number}" : null,
            $this->pre_auth_no ? "Pre-Auth: {$this->pre_auth_no}" : null,
            $this->pre_auth_status ? "Status: {$this->pre_auth_status}" : null,
        ]);

        return !empty($parts) ? 'Insurance — ' . implode(' | ', $parts) : 'Insurance';
    }

    public function getFormattedSurgicalDrugsAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatSurgicalDrugs($this->medication_orders);
    }

    public function getFormattedClinicalSectionsAttribute(): array
    {
        return \App\Services\DischargeSummaryFormatter::formatClinicalSections($this);
    }

    /**
     * Build the default MRD number from an IP No (`MRD-{IP No}`).
     */
    public static function defaultMrdNo(?string $ipNo): string
    {
        $trimmed = trim((string) $ipNo);
        if ($trimmed === '') {
            return '';
        }

        return str_starts_with($trimmed, 'MRD-') ? $trimmed : 'MRD-' . $trimmed;
    }

    /**
     * Resolve the explicit MRD number or fall back to the `MRD-{IP No}` format.
     */
    public function getResolvedMrdNoAttribute(): string
    {
        $explicit = trim((string) $this->mrd_no);
        if ($explicit !== '') {
            return $explicit;
        }

        return self::defaultMrdNo($this->ip_no);
    }
}
