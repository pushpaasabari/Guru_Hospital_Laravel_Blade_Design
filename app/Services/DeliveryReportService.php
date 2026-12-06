<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\ClinicalStaff;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DeliveryReportService
{
    public const CATEGORY_PRIMI = 'primi';
    public const CATEGORY_G2 = 'g2';
    public const CATEGORY_G3 = 'g3';
    public const CATEGORY_G4 = 'g4';
    public const CATEGORY_G5 = 'g5';
    public const CATEGORY_MTP = 'mtp';
    public const CATEGORY_TWINS = 'twins';
    public const CATEGORY_OTHER = 'other';

    public const CATEGORY_LABELS = [
        self::CATEGORY_PRIMI => 'Primi',
        self::CATEGORY_G2 => 'G2',
        self::CATEGORY_G3 => 'G3',
        self::CATEGORY_G4 => 'G4',
        self::CATEGORY_G5 => 'G5',
        self::CATEGORY_MTP => 'MTP',
        self::CATEGORY_TWINS => 'Twins',
        self::CATEGORY_OTHER => 'Other / Unspecified',
    ];

    public const CATEGORY_DESCRIPTIONS = [
        self::CATEGORY_PRIMI => 'Primigravida / G1',
        self::CATEGORY_G2 => 'Gravida 2 (G2)',
        self::CATEGORY_G3 => 'Gravida 3 (G3)',
        self::CATEGORY_G4 => 'Gravida 4 (G4)',
        self::CATEGORY_G5 => 'Gravida 5 / G5+',
        self::CATEGORY_MTP => 'Medical Termination of Pregnancy',
        self::CATEGORY_OTHER => 'Gravida not recorded',
    ];

    public const PRIMARY_CATEGORIES = [
        self::CATEGORY_PRIMI,
        self::CATEGORY_G2,
        self::CATEGORY_G3,
        self::CATEGORY_G4,
        self::CATEGORY_G5,
        self::CATEGORY_MTP,
    ];

    /**
     * Build complete Delivery & MTP Report payload with category breakdown, metrics, and rows.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildReportData(array $filters = []): array
    {
        $categoryFilter = strtolower(trim((string) ($filters['category'] ?? 'all')));
        if (!in_array($categoryFilter, array_merge(['all'], array_keys(self::CATEGORY_LABELS)), true)) {
            $categoryFilter = 'all';
        }

        $deliveryMode = strtolower(trim((string) ($filters['delivery_mode'] ?? '')));
        if (!in_array($deliveryMode, ['', 'lscs', 'normal', 'mtp', 'other'], true)) {
            $deliveryMode = '';
        }

        $dateBasis = (string) ($filters['date_basis'] ?? 'admission');
        if (!in_array($dateBasis, ['admission', 'procedure', 'discharge'], true)) {
            $dateBasis = 'admission';
        }

        $tzNow = Carbon::now(config('app.timezone') ?: 'Asia/Kolkata');
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        $allDates = filter_var($filters['all_dates'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $hasExplicitYear = array_key_exists('year', $filters) && trim((string) $filters['year']) !== '';
        $hasExplicitMonth = array_key_exists('month', $filters) && trim((string) $filters['month']) !== '';
        $hasExplicitDateRange = $dateFrom !== '' || $dateTo !== '';

        if ($allDates) {
            $yearFilter = 'all';
            $rawMonth = 'all';
        } elseif ($hasExplicitDateRange && !$hasExplicitYear && !$hasExplicitMonth) {
            $yearFilter = 'all';
            $rawMonth = 'all';
        } else {
            $rawMonth = $hasExplicitMonth
                ? trim((string) $filters['month'])
                : ($hasExplicitYear ? 'all' : $tzNow->format('Y-m'));

            if ($hasExplicitYear) {
                $rawYear = trim((string) $filters['year']);
            } elseif ($hasExplicitMonth && preg_match('/^(\d{4})-\d{2}$/', $rawMonth, $ym)) {
                $rawYear = $ym[1];
            } elseif ($hasExplicitMonth && is_numeric($rawMonth)) {
                $rawYear = $tzNow->format('Y');
            } elseif ($hasExplicitMonth) {
                $rawYear = 'all';
            } else {
                $rawYear = $tzNow->format('Y');
            }

            $yearFilter = (is_numeric($rawYear) && (int) $rawYear >= 2020 && (int) $rawYear <= 2040)
                ? (int) $rawYear
                : 'all';
        }

        $doctor = trim((string) ($filters['doctor'] ?? ''));
        $format = trim((string) ($filters['format'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));
        $babySex = strtolower(trim((string) ($filters['baby_sex'] ?? '')));

        $query = $this->baseObstetricQuery();

        $dateColumn = match ($dateBasis) {
            'procedure' => 'procedure_at',
            'discharge' => 'discharge_at',
            default => 'admission_at',
        };

        if ($yearFilter !== 'all' && $dateFrom === '' && $dateTo === '') {
            $query->whereYear($dateColumn, $yearFilter);
        }

        if ($dateFrom !== '') {
            $query->whereDate($dateColumn, '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->whereDate($dateColumn, '<=', $dateTo);
        }

        if ($format !== '') {
            $query->where('format', $format);
        }

        if ($doctor !== '') {
            $query->where(function (Builder $q) use ($doctor) {
                $q->where('surgeon', 'like', "%{$doctor}%")
                    ->orWhere('assisted_surgeon', 'like', "%{$doctor}%")
                    ->orWhere('consultant', 'like', "%{$doctor}%")
                    ->orWhere('pediatrician_name', 'like', "%{$doctor}%");
            });
        }

        if ($babySex !== '') {
            $query->whereHas('newborns', function (Builder $q) use ($babySex) {
                $q->whereRaw('LOWER(sex) = ?', [$babySex]);
            });
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('patient_name', 'like', "%{$search}%")
                    ->orWhere('uhid', 'like', "%{$search}%")
                    ->orWhere('ip_no', 'like', "%{$search}%")
                    ->orWhere('mrd_no', 'like', "%{$search}%")
                    ->orWhere('diagnosis', 'like', "%{$search}%")
                    ->orWhere('clinical_history', 'like', "%{$search}%")
                    ->orWhere('procedure_name', 'like', "%{$search}%")
                    ->orWhere('procedure_done', 'like', "%{$search}%")
                    ->orWhere('icd_code', 'like', "%{$search}%");
            });
        }

        $admissions = $query
            ->orderByDesc($dateColumn)
            ->orderByDesc('admission_at')
            ->orderByDesc('id')
            ->get();

        // Annotate every matched obstetric/MTP case before category/mode/month filtering
        $baseClassified = $admissions->map(fn (Admission $adm) => $this->transformAdmissionRow($adm, $dateBasis));

        // Optional delivery mode filter applies cleanly to monthly breakdown, category summary, and rows
        $modeFiltered = $deliveryMode !== ''
            ? $baseClassified->filter(fn (array $row) => $row['delivery_mode'] === $deliveryMode)->values()
            : $baseClassified;

        $resolvedMonthKey = $this->resolveMonthKeyFilter($rawMonth, $yearFilter);
        $monthlyBreakdown = $this->buildMonthlyBreakdown($modeFiltered, $yearFilter);

        $scopedForCards = $resolvedMonthKey !== null
            ? $modeFiltered->filter(fn (array $row) => $row['basis_month_key'] === $resolvedMonthKey)->values()
            : $modeFiltered;

        $categorySummary = $this->buildCategoryBreakdown($scopedForCards);
        $twinsSummary = $this->buildTwinsSummary($scopedForCards);
        $overallMetrics = $this->buildOverallMetrics($scopedForCards, $categorySummary);

        $filteredRows = match ($categoryFilter) {
            'all' => $scopedForCards,
            self::CATEGORY_TWINS => $scopedForCards->filter(fn (array $row) => !empty($row['is_twins']))->values(),
            default => $scopedForCards->filter(fn (array $row) => $row['category'] === $categoryFilter)->values(),
        };

        return [
            'rows' => $filteredRows->values()->all(),
            'allRows' => $scopedForCards->values()->all(),
            'categoryBreakdown' => $categorySummary,
            'monthlyBreakdown' => $monthlyBreakdown,
            'twinsSummary' => $twinsSummary,
            'metrics' => $overallMetrics,
            'doctors' => $this->getObstetricDoctors(),
            'availableYears' => $this->getAvailableYears($yearFilter),
            'filters' => [
                'category' => $categoryFilter,
                'delivery_mode' => $deliveryMode,
                'date_basis' => $dateBasis,
                'year' => (string) $yearFilter,
                'month' => $resolvedMonthKey ?: 'all',
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'all_dates' => $allDates,
                'doctor' => $doctor,
                'format' => $format,
                'search' => $search,
                'baby_sex' => $babySex,
            ],
        ];
    }

    /**
     * Classify an obstetric admission into Primi, G2, G3, G4, G5, MTP, or Other/Unspecified,
     * along with twin gestation/delivery flag.
     *
     * @return array{category: string, category_label: string, gravida_group: string|null, is_mtp: bool, is_twins: bool, delivery_mode: string, delivery_mode_label: string}
     */
    public function classifyAdmission(Admission $admission): array
    {
        $isMtp = $this->detectMtp($admission);
        $isTwins = $this->detectTwins($admission);
        $gravidaGroup = $this->detectGravidaGroup($admission);
        $deliveryMode = $this->detectDeliveryMode($admission, $isMtp);

        // MTP takes primary register bucket when clinically coded/recorded as termination
        $category = $isMtp
            ? self::CATEGORY_MTP
            : ($gravidaGroup ?? self::CATEGORY_OTHER);

        $modeLabels = [
            'lscs' => 'LSCS',
            'normal' => 'Normal / Vaginal',
            'mtp' => 'MTP / Evacuation',
            'other' => 'Other OBG Procedure',
        ];

        return [
            'category' => $category,
            'category_label' => self::CATEGORY_LABELS[$category] ?? 'Other',
            'gravida_group' => $gravidaGroup,
            'is_mtp' => $isMtp,
            'is_twins' => $isTwins,
            'delivery_mode' => $deliveryMode,
            'delivery_mode_label' => $modeLabels[$deliveryMode] ?? 'Other',
        ];
    }

    /**
     * Detect whether the admission involves a twin gestation / delivery.
     */
    protected function detectTwins(Admission $admission): bool
    {
        if ($admission->newborns && $admission->newborns->count() >= 2) {
            return true;
        }

        $haystack = implode("\n", array_filter([
            $admission->diagnosis,
            $admission->procedure_done,
            $admission->procedure_name,
            $admission->icd_code,
            $admission->clinical_history,
        ]));

        if ($haystack === '') {
            return false;
        }

        return (bool) preg_match(
            '/\b(?:TWINS?|TWIN\s*[AB]|DCDA|MCDA|MCMA|TWIN\s+(?:GESTATION|PREGNANCY|DELIVERY)|O30\.0\d*|O84\.2)\b/i',
            $haystack
        );
    }

    /**
     * Detect whether the admission is an MTP (Medical Termination of Pregnancy).
     */
    protected function detectMtp(Admission $admission): bool
    {
        // Exclude confirmed live-birth delivery records unless no newborns & explicit MTP clinical indication
        $haystack = implode("\n", array_filter([
            $admission->diagnosis,
            $admission->procedure_done,
            $admission->procedure_name,
            $admission->icd_code,
            $admission->clinical_history,
        ]));

        if ($haystack === '') {
            return false;
        }

        if ($admission->newborns && $admission->newborns->count() > 0) {
            return false;
        }

        return (bool) preg_match(
            '/\b(?:M\.?T\.?P\.?|MEDICAL\s+TERMINATION(?:\s+OF\s+PREGNANCY)?|TERMINATION\s+OF\s+PREGNANCY|ELECTIVE\s+ABORTION|MEDICAL\s+ABORTION|O04(?:\.\d+)?)\b/i',
            $haystack
        );
    }

    /**
     * Detect Gravida rank (primi/G1, G2, G3, G4, G5/G5+) from clinical fields in priority order.
     */
    protected function detectGravidaGroup(Admission $admission): ?string
    {
        $orderedSources = [
            (string) ($admission->diagnosis ?? ''),
            (string) ($admission->clinical_history ?? ''),
            (string) ($admission->examination ?? ''),
            trim((string) ($admission->procedure_done ?? '') . ' ' . (string) ($admission->procedure_name ?? '')),
        ];

        foreach ($orderedSources as $text) {
            if (trim($text) === '') {
                continue;
            }

            if (preg_match('/\b(?:PRIMI(?:GRAVIDA)?|FIRST\s+GRAVIDA)\b/i', $text)) {
                return self::CATEGORY_PRIMI;
            }

            if (preg_match('/(?<![A-Z0-9])G\s*[-]?\s*(\d{1,2})(?![0-9])/i', $text, $m)) {
                return $this->mapGravidaNumber((int) $m[1]);
            }

            if (preg_match('/\bGRAVIDA\s*[-]?\s*(\d{1,2})\b/i', $text, $m)) {
                return $this->mapGravidaNumber((int) $m[1]);
            }

            if (preg_match('/\bGRAND\s+MULTI(?:PARA|GRAVIDA)?\b/i', $text)) {
                return self::CATEGORY_G5;
            }
        }

        return null;
    }

    protected function mapGravidaNumber(int $num): ?string
    {
        if ($num === 1) {
            return self::CATEGORY_PRIMI;
        }
        if ($num === 2) {
            return self::CATEGORY_G2;
        }
        if ($num === 3) {
            return self::CATEGORY_G3;
        }
        if ($num === 4) {
            return self::CATEGORY_G4;
        }
        if ($num >= 5) {
            return self::CATEGORY_G5;
        }

        return null;
    }

    protected function detectDeliveryMode(Admission $admission, bool $isMtp): string
    {
        $proc = strtolower(trim(implode(' ', array_filter([
            $admission->procedure_done,
            $admission->procedure_name,
            $admission->icd_code,
        ]))));

        if ($isMtp) {
            return 'mtp';
        }

        if (
            str_contains($proc, 'lscs')
            || str_contains($proc, 'caesarean')
            || str_contains($proc, 'cesarean')
            || str_contains($proc, 'o82')
        ) {
            return 'lscs';
        }

        if (
            str_contains($proc, 'normal')
            || str_contains($proc, 'vaginal')
            || str_contains($proc, 'ftnd')
            || str_contains($proc, 'labour natural')
            || str_contains($proc, 'nvd')
            || str_contains($proc, 'breech')
            || str_contains($proc, 'vacuum')
            || str_contains($proc, 'forceps')
            || str_contains($proc, 'episiotomy')
            || str_contains($proc, 'o80')
            || str_contains($proc, 'o81')
        ) {
            return 'normal';
        }

        if ($admission->newborns && $admission->newborns->count() > 0) {
            return 'other';
        }

        return 'other';
    }

    protected function baseObstetricQuery(): Builder
    {
        return Admission::query()
            ->select([
                'id', 'patient_name', 'uhid', 'ip_no', 'mrd_no', 'age', 'sex',
                'admission_at', 'procedure_at', 'discharge_at',
                'consultant', 'surgeon', 'assisted_surgeon', 'pediatrician_name', 'department',
                'diagnosis', 'clinical_history', 'examination',
                'procedure_name', 'procedure_done', 'icd_code',
                'format', 'surgery_type', 'status',
            ])
            ->with('newborns')
            ->where('status', '!=', 'superseded')
            ->where(function (Builder $q) {
                $q->where('surgery_type', 'delivery')
                    ->orWhereHas('newborns')
                    ->orWhere('diagnosis', 'like', '%MTP%')
                    ->orWhere('diagnosis', 'like', '%M.T.P%')
                    ->orWhere('diagnosis', 'like', '%TERMINATION OF PREGNANCY%')
                    ->orWhere('diagnosis', 'like', '%MEDICAL TERMINATION%')
                    ->orWhere('procedure_done', 'like', '%MTP%')
                    ->orWhere('procedure_done', 'like', '%M.T.P%')
                    ->orWhere('procedure_done', 'like', '%TERMINATION%')
                    ->orWhere('procedure_name', 'like', '%MTP%')
                    ->orWhere('procedure_name', 'like', '%M.T.P%')
                    ->orWhere('procedure_name', 'like', '%TERMINATION%')
                    ->orWhere('clinical_history', 'like', '%MTP%')
                    ->orWhere('icd_code', 'like', '%O04%')
                    ->orWhere('diagnosis', 'like', '%TWIN%')
                    ->orWhere('diagnosis', 'like', '%DCDA%')
                    ->orWhere('diagnosis', 'like', '%MCDA%')
                    ->orWhere('procedure_done', 'like', '%TWIN%')
                    ->orWhere('procedure_name', 'like', '%TWIN%')
                    ->orWhere('clinical_history', 'like', '%TWIN%')
                    ->orWhere('icd_code', 'like', '%O30.0%')
                    ->orWhere('icd_code', 'like', '%O84.2%');
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function transformAdmissionRow(Admission $adm, string $dateBasis = 'admission'): array
    {
        $classification = $this->classifyAdmission($adm);
        $newborns = $adm->newborns ?? collect();
        $maleCount = $newborns->filter(fn ($b) => in_array(strtolower(trim((string) $b->sex)), ['male', 'boy'], true))->count();
        $femaleCount = $newborns->filter(fn ($b) => in_array(strtolower(trim((string) $b->sex)), ['female', 'girl'], true))->count();
        $procText = trim((string) ($adm->procedure_done ?: $adm->procedure_name));
        $hasSterilisation = (bool) preg_match('/\b(sterili[sz]ation|tubal|tat|pps|tubectomy|b\/l\s*tubal)\b/i', $procText . ' ' . ($adm->diagnosis ?? '') . ' ' . ($adm->icd_code ?? ''));

        $firstBabyAt = $newborns->first()?->birth_at;
        $eventDate = $adm->procedure_at ?: ($firstBabyAt ?: $adm->admission_at);
        $basisRaw = match ($dateBasis) {
            'procedure' => $eventDate,
            'discharge' => $adm->discharge_at ?: $adm->admission_at,
            default => $adm->admission_at,
        };
        $basisMonthKey = $basisRaw ? Carbon::parse($basisRaw)->format('Y-m') : null;

        return [
            'id' => $adm->id,
            'basis_month_key' => $basisMonthKey,
            'patient_name' => (string) $adm->patient_name,
            'uhid' => (string) ($adm->uhid ?? ''),
            'ip_no' => (string) ($adm->ip_no ?? ''),
            'mrd_no' => (string) $adm->resolved_mrd_no,
            'age' => $adm->age ? (string) $adm->age : null,
            'admission_at' => $adm->admission_at ? Carbon::parse($adm->admission_at)->format('Y-m-d H:i:s') : null,
            'admission_date_display' => $adm->admission_at ? Carbon::parse($adm->admission_at)->format('d.m.Y') : '',
            'procedure_at' => $adm->procedure_at ? Carbon::parse($adm->procedure_at)->format('Y-m-d H:i:s') : null,
            'delivery_date_display' => $eventDate ? Carbon::parse($eventDate)->format('d.m.Y h:i A') : '',
            'discharge_at' => $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('Y-m-d H:i:s') : null,
            'discharge_date_display' => $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('d.m.Y') : '',
            'diagnosis' => trim((string) ($adm->diagnosis ?? '')),
            'icd_code' => trim((string) ($adm->icd_code ?? '')),
            'procedure_done' => $procText ?: 'Delivery',
            'surgeon' => trim((string) ($adm->surgeon ?: $adm->consultant)),
            'consultant' => trim((string) ($adm->consultant ?? '')),
            'pediatrician_name' => trim((string) ($adm->pediatrician_name ?? '')),
            'format' => (string) ($adm->format ?? ''),
            'surgery_type' => (string) ($adm->surgery_type ?? ''),
            'status' => (string) ($adm->status ?? ''),
            'category' => $classification['category'],
            'category_label' => $classification['category_label'],
            'gravida_group' => $classification['gravida_group'],
            'gravida_label' => $classification['gravida_group']
                ? (self::CATEGORY_LABELS[$classification['gravida_group']] ?? null)
                : null,
            'is_mtp' => $classification['is_mtp'],
            'is_twins' => $classification['is_twins'],
            'delivery_mode' => $classification['delivery_mode'],
            'delivery_mode_label' => $classification['delivery_mode_label'],
            'has_sterilisation' => $hasSterilisation,
            'babies_count' => $newborns->count(),
            'male_babies' => $maleCount,
            'female_babies' => $femaleCount,
            'newborns' => $newborns->map(fn ($b) => [
                'id' => $b->id,
                'sex' => (string) ($b->sex ?? ''),
                'birth_weight_kg' => $b->birth_weight_kg,
                'apgar_1_min' => $b->apgar_1_min,
                'apgar_5_min' => $b->apgar_5_min,
            ])->values()->all(),
        ];
    }

    /**
     * Build summary rows for Primi, G2, G3, G4, G5, MTP, and Other/Unspecified.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildCategoryBreakdown(Collection $rows): array
    {
        $totalAll = $rows->count();
        $categories = array_merge(self::PRIMARY_CATEGORIES, [self::CATEGORY_OTHER]);
        $result = [];

        foreach ($categories as $key) {
            $subset = $rows->filter(fn (array $r) => $r['category'] === $key);
            $count = $subset->count();

            // Always show the 6 requested buckets (Primi..G5, MTP); include 'other' only if any exist
            if ($key === self::CATEGORY_OTHER && $count === 0) {
                continue;
            }

            $result[] = [
                'key' => $key,
                'label' => self::CATEGORY_LABELS[$key],
                'description' => self::CATEGORY_DESCRIPTIONS[$key],
                'total' => $count,
                'share_pct' => $totalAll > 0 ? round(($count / $totalAll) * 100, 1) : 0,
                'lscs_count' => $subset->where('delivery_mode', 'lscs')->count(),
                'normal_count' => $subset->where('delivery_mode', 'normal')->count(),
                'mtp_mode_count' => $subset->where('delivery_mode', 'mtp')->count(),
                'other_mode_count' => $subset->where('delivery_mode', 'other')->count(),
                'sterilisation_count' => $subset->where('has_sterilisation', true)->count(),
                'twins_count' => $subset->where('is_twins', true)->count(),
                'babies_count' => (int) $subset->sum('babies_count'),
                'male_babies' => (int) $subset->sum('male_babies'),
                'female_babies' => (int) $subset->sum('female_babies'),
            ];
        }

        return $result;
    }

    /**
     * Build dedicated summary metrics for Twin gestation / delivery cases across all categories.
     *
     * @return array<string, mixed>
     */
    protected function buildTwinsSummary(Collection $rows): array
    {
        $totalAll = $rows->count();
        $twins = $rows->where('is_twins', true);
        $count = $twins->count();

        return [
            'key' => self::CATEGORY_TWINS,
            'label' => self::CATEGORY_LABELS[self::CATEGORY_TWINS],
            'description' => 'Twin gestation / multiple birth cases',
            'total' => $count,
            'share_pct' => $totalAll > 0 ? round(($count / $totalAll) * 100, 1) : 0,
            'lscs_count' => $twins->where('delivery_mode', 'lscs')->count(),
            'normal_count' => $twins->where('delivery_mode', 'normal')->count(),
            'mtp_mode_count' => $twins->where('delivery_mode', 'mtp')->count(),
            'sterilisation_count' => $twins->where('has_sterilisation', true)->count(),
            'twins_count' => $count,
            'babies_count' => (int) $twins->sum('babies_count'),
            'male_babies' => (int) $twins->sum('male_babies'),
            'female_babies' => (int) $twins->sum('female_babies'),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $categorySummary
     * @return array<string, mixed>
     */
    protected function buildOverallMetrics(Collection $rows, array $categorySummary): array
    {
        $byKey = [];
        foreach ($categorySummary as $item) {
            $byKey[$item['key']] = $item['total'];
        }

        return [
            'total_cases' => $rows->count(),
            'primi_count' => $byKey[self::CATEGORY_PRIMI] ?? 0,
            'g2_count' => $byKey[self::CATEGORY_G2] ?? 0,
            'g3_count' => $byKey[self::CATEGORY_G3] ?? 0,
            'g4_count' => $byKey[self::CATEGORY_G4] ?? 0,
            'g5_count' => $byKey[self::CATEGORY_G5] ?? 0,
            'mtp_count' => $byKey[self::CATEGORY_MTP] ?? 0,
            'twins_count' => $rows->where('is_twins', true)->count(),
            'other_count' => $byKey[self::CATEGORY_OTHER] ?? 0,
            'lscs_count' => $rows->where('delivery_mode', 'lscs')->count(),
            'normal_count' => $rows->where('delivery_mode', 'normal')->count(),
            'sterilisation_count' => $rows->where('has_sterilisation', true)->count(),
            'total_babies' => (int) $rows->sum('babies_count'),
            'male_babies' => (int) $rows->sum('male_babies'),
            'female_babies' => (int) $rows->sum('female_babies'),
        ];
    }

    /**
     * Build month-by-month breakdown across Primi, G2, G3, G4, G5, MTP, Twins, mode, and newborns.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildMonthlyBreakdown(Collection $rows, int|string $yearFilter): array
    {
        $grouped = $rows
            ->filter(fn (array $r) => !empty($r['basis_month_key']))
            ->groupBy('basis_month_key');

        $monthKeys = [];
        if (is_int($yearFilter)) {
            for ($m = 1; $m <= 12; $m++) {
                $monthKeys[] = sprintf('%04d-%02d', $yearFilter, $m);
            }
        } else {
            $monthKeys = $grouped->keys()->map(fn ($k) => (string) $k)->sort()->values()->all();
        }

        $result = [];
        foreach ($monthKeys as $key) {
            $subset = $grouped->get($key, collect());
            try {
                $dt = Carbon::createFromFormat('Y-m', $key)->startOfMonth();
            } catch (\Throwable) {
                continue;
            }

            $result[] = [
                'month_key' => $key,
                'month_label' => $dt->format('F Y'),
                'month_short' => $dt->format('M Y'),
                'year' => (int) $dt->format('Y'),
                'month_num' => (int) $dt->format('n'),
                'total_cases' => $subset->count(),
                'primi_count' => $subset->where('category', self::CATEGORY_PRIMI)->count(),
                'g2_count' => $subset->where('category', self::CATEGORY_G2)->count(),
                'g3_count' => $subset->where('category', self::CATEGORY_G3)->count(),
                'g4_count' => $subset->where('category', self::CATEGORY_G4)->count(),
                'g5_count' => $subset->where('category', self::CATEGORY_G5)->count(),
                'mtp_count' => $subset->where('category', self::CATEGORY_MTP)->count(),
                'other_count' => $subset->where('category', self::CATEGORY_OTHER)->count(),
                'twins_count' => $subset->where('is_twins', true)->count(),
                'lscs_count' => $subset->where('delivery_mode', 'lscs')->count(),
                'normal_count' => $subset->where('delivery_mode', 'normal')->count(),
                'sterilisation_count' => $subset->where('has_sterilisation', true)->count(),
                'babies_count' => (int) $subset->sum('babies_count'),
                'male_babies' => (int) $subset->sum('male_babies'),
                'female_babies' => (int) $subset->sum('female_babies'),
            ];
        }

        return $result;
    }

    protected function resolveMonthKeyFilter(string $rawMonth, int|string $yearFilter): ?string
    {
        if ($rawMonth === '' || strtolower($rawMonth) === 'all') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}$/', $rawMonth)) {
            return $rawMonth;
        }

        if (is_int($yearFilter) && is_numeric($rawMonth)) {
            $m = (int) $rawMonth;
            if ($m >= 1 && $m <= 12) {
                return sprintf('%04d-%02d', $yearFilter, $m);
            }
        }

        return null;
    }

    /**
     * @return array<int, int>
     */
    protected function getAvailableYears(int|string $selectedYear): array
    {
        $minDate = $this->baseObstetricQuery()->min('admission_at');
        $maxDate = $this->baseObstetricQuery()->max('admission_at');
        $nowYear = (int) now(config('app.timezone', 'Asia/Kolkata'))->format('Y');

        $minY = $minDate ? (int) Carbon::parse($minDate)->format('Y') : $nowYear;
        $maxY = $maxDate ? (int) Carbon::parse($maxDate)->format('Y') : $nowYear;

        $start = min($minY, $nowYear - 1, is_int($selectedYear) ? $selectedYear : $nowYear);
        $end = max($maxY, $nowYear, is_int($selectedYear) ? $selectedYear : $nowYear);

        return range($start, $end);
    }

    /**
     * @return array<int, string>
     */
    protected function getObstetricDoctors(): array
    {
        $names = [];
        foreach (ClinicalStaff::cachedActive() as $staff) {
            if (
                $staff->matchesRole('consultant_doctor')
                || $staff->matchesRole('surgeon')
                || $staff->matchesRole('consultant_pediatrician')
            ) {
                $clean = trim((string) $staff->name);
                if ($clean !== '') {
                    $names[mb_strtolower($clean)] = $clean;
                }
            }
        }

        $list = array_values($names);
        natcasesort($list);

        return array_values($list);
    }
}
