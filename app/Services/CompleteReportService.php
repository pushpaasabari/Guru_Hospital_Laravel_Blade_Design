<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\Newborn;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CompleteReportService
{
    /**
     * Build Executive Abstract metrics, breakdowns, trends, and obstetric summary
     * for a collection of Admission records (with `newborns` loaded).
     *
     * @param  Collection<int, Admission>  $records
     * @param  Collection<int, Admission>|null  $obstetricRecords  Optional cohort filtered by newborn birth_at (falls back to $records).
     * @return array{metrics: array<string, mixed>, abstract: array<string, mixed>}
     */
    public function build(
        Collection $records,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        bool $allDates = false,
        ?Collection $obstetricRecords = null
    ): array {
        $tz = (string) (config('app.timezone') ?: 'Asia/Kolkata');
        $totalCases = $records->count();

        $dischargedCount = 0;
        $activeInWardCount = 0;
        $cancelledCount = 0;
        $atRequestCount = 0;
        $mrdSignedCount = 0;
        $icdCodedCount = 0;
        $insuranceCount = 0;
        $cashCount = 0;

        $stayDaysSum = 0;
        $stayDaysCount = 0;

        $deliveryCount = 0;
        $babiesTotal = 0;
        $babiesMale = 0;
        $babiesFemale = 0;
        $babiesOther = 0;
        $multipleBirthsCount = 0;
        $birthWeights = [];

        $workflowCounts = [];
        foreach (Admission::WORKFLOWS as $wf) {
            $workflowCounts[$wf] = [
                'key' => $wf,
                'label' => $this->workflowLabel($wf),
                'total' => 0,
                'discharged' => 0,
                'active' => 0,
                'cancelled' => 0,
            ];
        }

        $formatCounts = [];
        foreach (Admission::FORMATS as $fmt) {
            $formatCounts[$fmt] = [
                'key' => $fmt,
                'label' => Admission::formatDisplayLabel($fmt),
                'total' => 0,
            ];
        }

        $paymentCounts = [
            'cash' => ['key' => 'cash', 'label' => 'Cash / Self-Pay', 'total' => 0],
            'cmchistn' => ['key' => 'cmchistn', 'label' => 'CMCHISTN Govt Scheme', 'total' => 0],
            'private' => ['key' => 'private', 'label' => 'Private Insurance / TPA', 'total' => 0],
            'employee' => ['key' => 'employee', 'label' => 'Corporate / Employee', 'total' => 0],
            'other_insurance' => ['key' => 'other_insurance', 'label' => 'Other Insurance', 'total' => 0],
        ];

        $statusLabels = [
            'draft' => 'Draft',
            'ready_for_review' => 'Ready for Review',
            'returned_for_correction' => 'Returned for Correction',
            'approved' => 'Approved',
            'generated' => 'PDF Generated',
            'superseded' => 'Superseded',
        ];
        $statusCounts = [];
        foreach ($statusLabels as $key => $label) {
            $statusCounts[$key] = ['key' => $key, 'label' => $label, 'total' => 0];
        }

        $consultantMap = [];
        $procedureMap = [];
        $trendBuckets = [];

        $deliveryService = app(DeliveryReportService::class);
        $deliveryCategories = [];
        foreach (['primi', 'g2', 'g3', 'g4', 'g5', 'mtp', 'other'] as $catKey) {
            $deliveryCategories[$catKey] = [
                'key' => $catKey,
                'label' => DeliveryReportService::CATEGORY_LABELS[$catKey] ?? ucfirst($catKey),
                'total' => 0,
                'lscs' => 0,
                'normal' => 0,
                'mtp' => 0,
                'other_mode' => 0,
                'twins' => 0,
                'babies' => 0,
            ];
        }
        $deliveryModes = ['lscs' => 0, 'normal' => 0, 'mtp' => 0, 'other' => 0];
        $deliveryTwinsCount = 0;
        $deliveryRows = [];
        $birthRows = [];

        // Determine daily vs monthly trend granularity
        $granularity = $this->resolveTrendGranularity($records, $dateFrom, $dateTo, $allDates, $tz);

        foreach ($records as $adm) {
            $isCancelled = $adm->isCancelled();
            $isDischarged = !empty($adm->discharge_at);
            $isActive = !$isDischarged && !$isCancelled;

            if ($isCancelled) {
                $cancelledCount++;
            } elseif ($isDischarged) {
                $dischargedCount++;
            } else {
                $activeInWardCount++;
            }

            if ($adm->isDischargeAtRequest()) {
                $atRequestCount++;
            }

            if (trim((string) $adm->mrd_incharge_name) !== '') {
                $mrdSignedCount++;
            }
            if (trim((string) $adm->icd_code) !== '') {
                $icdCodedCount++;
            }

            if ($isDischarged && $adm->admission_at && $adm->discharge_at) {
                $admitDay = Carbon::parse($adm->admission_at, $tz)->startOfDay();
                $dischDay = Carbon::parse($adm->discharge_at, $tz)->startOfDay();
                $stayDaysSum += max(1, (int) $admitDay->diffInDays($dischDay));
                $stayDaysCount++;
            }

            // Workflow breakdown
            $wfKey = in_array($adm->surgery_type, Admission::WORKFLOWS, true)
                ? (string) $adm->surgery_type
                : Admission::WORKFLOW_SURGICAL;
            $workflowCounts[$wfKey]['total']++;
            if ($isCancelled) {
                $workflowCounts[$wfKey]['cancelled']++;
            } elseif ($isDischarged) {
                $workflowCounts[$wfKey]['discharged']++;
            } else {
                $workflowCounts[$wfKey]['active']++;
            }

            // Format breakdown
            $fmtKey = strtolower(trim((string) $adm->format));
            if (!isset($formatCounts[$fmtKey])) {
                $fmtKey = Admission::FORMAT_GENERAL;
            }
            $formatCounts[$fmtKey]['total']++;

            // Payment breakdown
            $payKey = $this->resolvePaymentBucket($adm);
            $paymentCounts[$payKey]['total']++;
            if ($payKey === 'cash') {
                $cashCount++;
            } else {
                $insuranceCount++;
            }

            // Status breakdown
            $stKey = strtolower(trim((string) ($adm->status ?: 'draft')));
            if (!isset($statusCounts[$stKey])) {
                $statusCounts[$stKey] = [
                    'key' => $stKey,
                    'label' => ucwords(str_replace('_', ' ', $stKey)),
                    'total' => 0,
                ];
            }
            $statusCounts[$stKey]['total']++;

            // Procedure / Surgery Type summary (uses procedure_done, falling back to procedure_name)
            $rawProcedure = trim((string) ($adm->procedure_done ?: $adm->procedure_name));
            if ($rawProcedure !== '') {
                $normProcedure = strtoupper(preg_replace('/\s+/', ' ', $rawProcedure) ?: $rawProcedure);
                $procKey = $wfKey . '|' . $normProcedure;
                if (!isset($procedureMap[$procKey])) {
                    $procedureMap[$procKey] = [
                        'name' => $normProcedure,
                        'surgery_type' => $wfKey,
                        'surgery_type_label' => self::workflowLabel($wfKey),
                        'total' => 0,
                        'discharged' => 0,
                        'active' => 0,
                        'cancelled' => 0,
                    ];
                }
                $procedureMap[$procKey]['total']++;
                if ($isCancelled) {
                    $procedureMap[$procKey]['cancelled']++;
                } elseif ($isDischarged) {
                    $procedureMap[$procKey]['discharged']++;
                } else {
                    $procedureMap[$procKey]['active']++;
                }
            }

            // Consultant workload breakdown
            $docName = trim((string) ($adm->consultant ?: $adm->surgeon ?: 'Unassigned'));
            if ($docName === '') {
                $docName = 'Unassigned';
            }
            if (!isset($consultantMap[$docName])) {
                $consultantMap[$docName] = [
                    'name' => $docName,
                    'total' => 0,
                    'delivery' => 0,
                    'surgical' => 0,
                    'urology' => 0,
                    'medical' => 0,
                    'observation' => 0,
                    'discharged' => 0,
                    'active' => 0,
                    'cancelled' => 0,
                ];
            }
            $consultantMap[$docName]['total']++;
            if ($wfKey === Admission::WORKFLOW_DELIVERY) {
                $consultantMap[$docName]['delivery']++;
            } elseif ($wfKey === Admission::WORKFLOW_UROLOGY) {
                $consultantMap[$docName]['urology']++;
            } elseif ($wfKey === Admission::WORKFLOW_SURGICAL) {
                $consultantMap[$docName]['surgical']++;
            } elseif ($wfKey === Admission::WORKFLOW_MEDICAL) {
                $consultantMap[$docName]['medical']++;
            } else {
                $consultantMap[$docName]['observation']++;
            }
            if ($isCancelled) {
                $consultantMap[$docName]['cancelled']++;
            } elseif ($isDischarged) {
                $consultantMap[$docName]['discharged']++;
            } else {
                $consultantMap[$docName]['active']++;
            }

            // Trend buckets keyed by admission date
            if ($adm->admission_at) {
                $dt = Carbon::parse($adm->admission_at, $tz);
                $bucketKey = $granularity === 'day' ? $dt->format('Y-m-d') : $dt->format('Y-m');
                $bucketLabel = $granularity === 'day' ? $dt->format('d M Y') : $dt->format('M Y');

                if (!isset($trendBuckets[$bucketKey])) {
                    $trendBuckets[$bucketKey] = [
                        'key' => $bucketKey,
                        'label' => $bucketLabel,
                        'admissions' => 0,
                        'discharged' => 0,
                        'active' => 0,
                        'cancelled' => 0,
                        'deliveries' => 0,
                        'surgeries' => 0,
                        'medical' => 0,
                        'observation' => 0,
                    ];
                }

                $trendBuckets[$bucketKey]['admissions']++;
                if ($isCancelled) {
                    $trendBuckets[$bucketKey]['cancelled']++;
                } elseif ($isDischarged) {
                    $trendBuckets[$bucketKey]['discharged']++;
                } else {
                    $trendBuckets[$bucketKey]['active']++;
                }

                if ($wfKey === Admission::WORKFLOW_DELIVERY) {
                    $trendBuckets[$bucketKey]['deliveries']++;
                } elseif (in_array($wfKey, Admission::SURGICAL_WORKFLOWS, true)) {
                    $trendBuckets[$bucketKey]['surgeries']++;
                } elseif ($wfKey === Admission::WORKFLOW_MEDICAL) {
                    $trendBuckets[$bucketKey]['medical']++;
                } else {
                    $trendBuckets[$bucketKey]['observation']++;
                }
            }
        }

        ksort($trendBuckets);

        // Build Obstetric, Delivery Report & Birth Details Register from birth-date-filtered cohort
        $obsSource = $obstetricRecords ?? $records;
        foreach ($obsSource as $adm) {
            $wfKey = in_array($adm->surgery_type, Admission::WORKFLOWS, true)
                ? (string) $adm->surgery_type
                : Admission::WORKFLOW_SURGICAL;
            $newborns = $adm->relationLoaded('newborns') ? $adm->newborns : collect();
            $isObstetricCase = $wfKey === Admission::WORKFLOW_DELIVERY || $newborns->isNotEmpty();
            if (!$isObstetricCase) {
                continue;
            }

            $isCancelled = $adm->isCancelled();
            if ($wfKey === Admission::WORKFLOW_DELIVERY) {
                $deliveryCount++;
            }
            if ($newborns->count() >= 2) {
                $multipleBirthsCount++;
            }

            $deliveryClass = $deliveryService->classifyAdmission($adm);
            $catKey = isset($deliveryCategories[$deliveryClass['category']])
                ? $deliveryClass['category']
                : 'other';
            $modeKey = isset($deliveryModes[$deliveryClass['delivery_mode']])
                ? $deliveryClass['delivery_mode']
                : 'other';

            $deliveryCategories[$catKey]['total']++;
            $deliveryModes[$modeKey]++;
            if ($modeKey === 'lscs') {
                $deliveryCategories[$catKey]['lscs']++;
            } elseif ($modeKey === 'normal') {
                $deliveryCategories[$catKey]['normal']++;
            } elseif ($modeKey === 'mtp') {
                $deliveryCategories[$catKey]['mtp']++;
            } else {
                $deliveryCategories[$catKey]['other_mode']++;
            }
            if ($deliveryClass['is_twins']) {
                $deliveryCategories[$catKey]['twins']++;
                $deliveryTwinsCount++;
            }
            $deliveryCategories[$catKey]['babies'] += $newborns->count();

            $firstBirthAt = $newborns->firstWhere('birth_at', '!=', null)?->birth_at;
            $deliveryDt = $firstBirthAt ?: ($adm->procedure_at ?: $adm->admission_at);
            $deliveryRows[] = [
                'admission_id' => $adm->id,
                'patient_name' => $adm->patient_name ?: '—',
                'age' => $adm->age,
                'uhid' => $adm->uhid ?: '',
                'ip_no' => $adm->ip_no ?: '',
                'mrd_no' => $adm->resolved_mrd_no ?: '',
                'contact' => $adm->contact ?: '',
                'admission_at' => $adm->admission_at?->toIso8601String(),
                'delivery_at' => $deliveryDt?->toIso8601String(),
                'discharge_at' => $adm->discharge_at?->toIso8601String(),
                'category' => $deliveryClass['category'],
                'category_label' => $deliveryClass['category_label'],
                'delivery_mode' => $deliveryClass['delivery_mode'],
                'delivery_mode_label' => $deliveryClass['delivery_mode_label'],
                'is_twins' => (bool) $deliveryClass['is_twins'],
                'is_mtp' => (bool) $deliveryClass['is_mtp'],
                'diagnosis' => $adm->diagnosis ?: '',
                'procedure_done' => $adm->procedure_done ?: ($adm->procedure_name ?: ''),
                'doctor' => $adm->surgeon ?: ($adm->consultant ?: '—'),
                'pediatrician' => $adm->pediatrician_name ?: '',
                'babies_count' => $newborns->count(),
                'status' => $adm->status ?: 'draft',
                'cancelled' => $isCancelled,
            ];

            foreach ($newborns as $baby) {
                $babiesTotal++;
                $sex = strtolower(trim((string) $baby->sex));
                if (in_array($sex, ['male', 'm', 'boy'], true)) {
                    $babiesMale++;
                    $sexLabel = 'Boy';
                } elseif (in_array($sex, ['female', 'f', 'girl'], true)) {
                    $babiesFemale++;
                    $sexLabel = 'Girl';
                } else {
                    $babiesOther++;
                    $sexLabel = trim((string) ($baby->sex ?? '')) ?: 'Not Recorded';
                }
                if ($baby->birth_weight_kg !== null && (float) $baby->birth_weight_kg > 0) {
                    $birthWeights[] = (float) $baby->birth_weight_kg;
                }

                $birthRows[] = [
                    'baby_id' => $baby->id,
                    'admission_id' => $adm->id,
                    'mother_name' => $adm->patient_name ?: '—',
                    'mother_age' => $adm->age,
                    'uhid' => $adm->uhid ?: '',
                    'ip_no' => $adm->ip_no ?: '',
                    'mrd_no' => $adm->resolved_mrd_no ?: '',
                    'contact' => $adm->contact ?: '',
                    'category_label' => $deliveryClass['category_label'] ?? 'Delivery',
                    'delivery_mode_label' => $deliveryClass['delivery_mode_label'] ?? 'Delivery',
                    'is_twins' => (bool) ($deliveryClass['is_twins'] ?? ($newborns->count() >= 2)),
                    'sex' => $baby->sex ?: '',
                    'sex_label' => $sexLabel,
                    'birth_at' => $baby->birth_at?->toIso8601String(),
                    'birth_weight_kg' => $baby->birth_weight_kg,
                    'discharge_weight_kg' => $baby->discharge_weight_kg,
                    'apgar_1_min' => $baby->apgar_1_min,
                    'apgar_5_min' => $baby->apgar_5_min,
                    'birth_vaccines_text' => Newborn::formatBirthVaccinesText(
                        $baby->birth_vaccines,
                        $baby->vaccine_dates,
                        $baby->vaccine_date
                    ),
                    'neonatal_care' => $baby->neonatal_care ?: '',
                    'notes' => $baby->notes ?: '',
                    'doctor' => $adm->surgeon ?: ($adm->consultant ?: '—'),
                    'pediatrician' => $adm->pediatrician_name ?: '',
                    'status' => $adm->status ?: 'draft',
                ];
            }
        }

        $chartSeries = $this->buildTrendChartSeries($trendBuckets, $granularity, $dateFrom, $dateTo, $allDates, $tz);

        $workflows = array_values(array_map(
            fn (array $row) => array_merge($row, ['pct' => $this->percentage($row['total'], $totalCases)]),
            $workflowCounts
        ));

        $formats = array_values(array_map(
            fn (array $row) => array_merge($row, ['pct' => $this->percentage($row['total'], $totalCases)]),
            $formatCounts
        ));

        $payments = array_values(array_map(
            fn (array $row) => array_merge($row, ['pct' => $this->percentage($row['total'], $totalCases)]),
            $paymentCounts
        ));

        $statuses = array_values(array_map(
            fn (array $row) => array_merge($row, ['pct' => $this->percentage($row['total'], $totalCases)]),
            $statusCounts
        ));

        usort($consultantMap, fn (array $a, array $b) => $b['total'] <=> $a['total'] ?: strcmp($a['name'], $b['name']));

        usort($procedureMap, fn (array $a, array $b) => $b['total'] <=> $a['total'] ?: strcmp($a['name'], $b['name']));
        $procedures = array_values(array_map(
            fn (array $row) => array_merge($row, ['pct' => $this->percentage($row['total'], $totalCases)]),
            $procedureMap
        ));

        $avgStayDays = $stayDaysCount > 0 ? round($stayDaysSum / $stayDaysCount, 1) : 0.0;
        $avgBirthWeight = count($birthWeights) > 0
            ? round(array_sum($birthWeights) / count($birthWeights), 2)
            : 0.0;

        usort($deliveryRows, fn (array $a, array $b) => strcmp((string) ($b['delivery_at'] ?: $b['admission_at']), (string) ($a['delivery_at'] ?: $a['admission_at'])));
        usort($birthRows, fn (array $a, array $b) => strcmp((string) ($b['birth_at'] ?? ''), (string) ($a['birth_at'] ?? '')));

        $surgicalTotal = $workflowCounts[Admission::WORKFLOW_SURGICAL]['total']
            + $workflowCounts[Admission::WORKFLOW_UROLOGY]['total'];

        return [
            'metrics' => [
                'total_cases' => $totalCases,
                'discharged_count' => $dischargedCount,
                'active_in_ward' => $activeInWardCount,
                'cancelled_count' => $cancelledCount,
                'at_request_count' => $atRequestCount,
                'delivery_count' => $deliveryCount,
                'surgical_count' => $surgicalTotal,
                'general_surgery_count' => $workflowCounts[Admission::WORKFLOW_SURGICAL]['total'],
                'urology_count' => $workflowCounts[Admission::WORKFLOW_UROLOGY]['total'],
                'medical_count' => $workflowCounts[Admission::WORKFLOW_MEDICAL]['total'],
                'observation_count' => $workflowCounts[Admission::WORKFLOW_OBSERVATION]['total'],
                'babies_total' => $babiesTotal,
                'babies_male' => $babiesMale,
                'babies_female' => $babiesFemale,
                'babies_other' => $babiesOther,
                'multiple_births_count' => $multipleBirthsCount,
                'avg_birth_weight_kg' => $avgBirthWeight,
                'insurance_count' => $insuranceCount,
                'cash_count' => $cashCount,
                'avg_stay_days' => $avgStayDays,
                'mrd_signed_count' => $mrdSignedCount,
                'icd_coded_count' => $icdCodedCount,
            ],
            'abstract' => [
                'workflows' => $workflows,
                'procedures' => $procedures,
                'formats' => $formats,
                'payments' => $payments,
                'statuses' => $statuses,
                'consultants' => array_values($consultantMap),
                'obstetric' => [
                    'total_deliveries' => $deliveryCount,
                    'babies_total' => $babiesTotal,
                    'male' => $babiesMale,
                    'female' => $babiesFemale,
                    'other' => $babiesOther,
                    'multiple_births_count' => $multipleBirthsCount,
                    'avg_birth_weight_kg' => $avgBirthWeight,
                ],
                'delivery_summary' => [
                    'total_deliveries' => count($deliveryRows),
                    'categories' => array_values($deliveryCategories),
                    'modes' => $deliveryModes,
                    'twins_count' => $deliveryTwinsCount,
                    'total_babies' => $babiesTotal,
                    'male_babies' => $babiesMale,
                    'female_babies' => $babiesFemale,
                    'other_babies' => $babiesOther,
                    'avg_birth_weight_kg' => $avgBirthWeight,
                ],
                'delivery_rows' => $deliveryRows,
                'birth_rows' => $birthRows,
                'trends' => [
                    'granularity' => $granularity,
                    'label' => $granularity === 'day' ? 'Daily Admission Trend' : 'Monthly Admission Trend',
                    'rows' => array_values($trendBuckets),
                    'chart_rows' => $chartSeries['rows'],
                    'peak' => $chartSeries['peak'],
                    'average' => $chartSeries['average'],
                ],
            ],
        ];
    }

    /**
     * Filter the loaded cohort down to a specific Detailed Register slice.
     *
     * @param  Collection<int, Admission>  $records
     * @return Collection<int, Admission>
     */
    public function filterDetailSlice(Collection $records, string $section): Collection
    {
        return match ($section) {
            'discharged' => $records->filter(fn (Admission $a) => !empty($a->discharge_at))->values(),
            'active' => $records->filter(fn (Admission $a) => empty($a->discharge_at) && !$a->isCancelled())->values(),
            'cancelled' => $records->filter(fn (Admission $a) => $a->isCancelled())->values(),
            'delivery' => $records->where('surgery_type', Admission::WORKFLOW_DELIVERY)->values(),
            'surgical' => $records->whereIn('surgery_type', Admission::SURGICAL_WORKFLOWS)->values(),
            'medical' => $records->where('surgery_type', Admission::WORKFLOW_MEDICAL)->values(),
            'observation' => $records->where('surgery_type', Admission::WORKFLOW_OBSERVATION)->values(),
            default => $records->values(),
        };
    }

    /**
     * Build a continuous calendar series (filling quiet days/months with zero)
     * so the Admission Graph renders evenly spaced bars without gaps.
     *
     * @param  array<string, array<string, mixed>>  $trendBuckets
     * @return array{rows: array<int, array<string, mixed>>, peak: ?array{label: string, short_label: string, admissions: int}, average: float}
     */
    protected function buildTrendChartSeries(
        array $trendBuckets,
        string $granularity,
        ?string $dateFrom,
        ?string $dateTo,
        bool $allDates,
        string $tz
    ): array {
        $start = null;
        $end = null;

        if (!$allDates && $dateFrom && $dateTo) {
            try {
                $start = Carbon::parse($dateFrom, $tz)->startOfDay();
                $end = Carbon::parse($dateTo, $tz)->startOfDay();
            } catch (\Throwable) {
                $start = null;
                $end = null;
            }
        } elseif (!empty($trendBuckets)) {
            $keys = array_keys($trendBuckets);
            try {
                $firstKey = reset($keys);
                $lastKey = end($keys);
                $start = $granularity === 'day'
                    ? Carbon::createFromFormat('Y-m-d', $firstKey, $tz)->startOfDay()
                    : Carbon::createFromFormat('Y-m', $firstKey, $tz)->startOfMonth();
                $end = $granularity === 'day'
                    ? Carbon::createFromFormat('Y-m-d', $lastKey, $tz)->startOfDay()
                    : Carbon::createFromFormat('Y-m', $lastKey, $tz)->startOfMonth();
            } catch (\Throwable) {
                $start = null;
                $end = null;
            }
        }

        $series = [];
        $canFillRange = false;

        if ($start && $end && $start->lte($end)) {
            if ($granularity === 'day' && $start->diffInDays($end) <= 62) {
                $canFillRange = true;
                $spansMultipleMonths = $start->format('Y-m') !== $end->format('Y-m');
                $cursor = $start->copy();
                while ($cursor->lte($end)) {
                    $key = $cursor->format('Y-m-d');
                    $existing = $trendBuckets[$key] ?? null;
                    $series[] = [
                        'key' => $key,
                        'label' => $cursor->format('d M Y'),
                        'short_label' => $spansMultipleMonths ? $cursor->format('d/m') : $cursor->format('d'),
                        'admissions' => (int) ($existing['admissions'] ?? 0),
                        'discharged' => (int) ($existing['discharged'] ?? 0),
                        'active' => (int) ($existing['active'] ?? 0),
                        'cancelled' => (int) ($existing['cancelled'] ?? 0),
                        'deliveries' => (int) ($existing['deliveries'] ?? 0),
                        'surgeries' => (int) ($existing['surgeries'] ?? 0),
                        'medical' => (int) ($existing['medical'] ?? 0),
                        'observation' => (int) ($existing['observation'] ?? 0),
                    ];
                    $cursor->addDay();
                }
            } elseif ($granularity === 'month' && $start->diffInMonths($end) <= 24) {
                $canFillRange = true;
                $spansMultipleYears = $start->format('Y') !== $end->format('Y');
                $cursor = $start->copy()->startOfMonth();
                $endMonth = $end->copy()->startOfMonth();
                while ($cursor->lte($endMonth)) {
                    $key = $cursor->format('Y-m');
                    $existing = $trendBuckets[$key] ?? null;
                    $series[] = [
                        'key' => $key,
                        'label' => $cursor->format('M Y'),
                        'short_label' => $spansMultipleYears ? $cursor->format("M 'y") : $cursor->format('M'),
                        'admissions' => (int) ($existing['admissions'] ?? 0),
                        'discharged' => (int) ($existing['discharged'] ?? 0),
                        'active' => (int) ($existing['active'] ?? 0),
                        'cancelled' => (int) ($existing['cancelled'] ?? 0),
                        'deliveries' => (int) ($existing['deliveries'] ?? 0),
                        'surgeries' => (int) ($existing['surgeries'] ?? 0),
                        'medical' => (int) ($existing['medical'] ?? 0),
                        'observation' => (int) ($existing['observation'] ?? 0),
                    ];
                    $cursor->addMonth();
                }
            }
        }

        if (!$canFillRange) {
            foreach ($trendBuckets as $row) {
                $series[] = array_merge($row, [
                    'short_label' => $row['label'],
                ]);
            }
        }

        $peak = null;
        $sum = 0;
        foreach ($series as $point) {
            $count = (int) $point['admissions'];
            $sum += $count;
            if ($count > 0 && ($peak === null || $count > $peak['admissions'])) {
                $peak = [
                    'label' => $point['label'],
                    'short_label' => $point['short_label'],
                    'admissions' => $count,
                ];
            }
        }

        $avg = count($series) > 0 ? round($sum / count($series), 1) : 0.0;

        return [
            'rows' => $series,
            'peak' => $peak,
            'average' => $avg,
        ];
    }

    protected function resolveTrendGranularity(
        Collection $records,
        ?string $dateFrom,
        ?string $dateTo,
        bool $allDates,
        string $tz
    ): string {
        if (!$allDates && $dateFrom && $dateTo) {
            try {
                $days = Carbon::parse($dateFrom, $tz)->diffInDays(Carbon::parse($dateTo, $tz));
                return $days <= 62 ? 'day' : 'month';
            } catch (\Throwable) {
                return 'day';
            }
        }

        $timestamps = $records->pluck('admission_at')->filter()->values();
        if ($timestamps->count() < 2) {
            return 'day';
        }

        $min = Carbon::parse($timestamps->min(), $tz);
        $max = Carbon::parse($timestamps->max(), $tz);

        return $min->diffInDays($max) <= 62 ? 'day' : 'month';
    }

    public static function workflowLabel(string $workflow): string
    {
        return match ($workflow) {
            Admission::WORKFLOW_DELIVERY => 'Delivery / Obstetric',
            Admission::WORKFLOW_SURGICAL => 'Surgical / Operative',
            Admission::WORKFLOW_UROLOGY => 'Urology',
            Admission::WORKFLOW_MEDICAL => 'Medical Case',
            Admission::WORKFLOW_OBSERVATION => 'Observation',
            default => ucwords(str_replace('_', ' ', $workflow)),
        };
    }

    protected function resolvePaymentBucket(Admission $adm): string
    {
        $fmt = strtolower(trim((string) $adm->format));
        $insType = strtolower(trim((string) $adm->insurance_type));
        $isIns = $adm->isInsurance() || in_array($fmt, [Admission::FORMAT_CMCHISTN, Admission::FORMAT_PRIVATE], true);

        if (!$isIns) {
            return 'cash';
        }
        if ($fmt === Admission::FORMAT_CMCHISTN || str_contains($insType, 'cmchistn') || str_contains($insType, 'govt')) {
            return 'cmchistn';
        }
        if ($fmt === Admission::FORMAT_PRIVATE || str_contains($insType, 'private') || str_contains($insType, 'tpa')) {
            return 'private';
        }
        if ($fmt === Admission::FORMAT_EMPLOYEE || str_contains($insType, 'employee') || str_contains($insType, 'corporate')) {
            return 'employee';
        }

        return 'other_insurance';
    }

    protected function percentage(int $part, int $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        return round(($part / $total) * 100, 1);
    }
}
