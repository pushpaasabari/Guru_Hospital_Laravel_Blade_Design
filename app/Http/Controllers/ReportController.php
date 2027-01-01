<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\AnesthesiaType;
use App\Models\ClinicalStaff;
use App\Models\FamilyWelfareMonthlyReport;
use App\Models\Newborn;
use App\Services\CompleteReportService;
use App\Services\DeliveryReportService;
use App\Services\DocumentPackPdfService;
use App\Services\FamilyWelfareMonthlyReportService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use App\Support\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * Report index redirects to month-wise census report.
     */
    public function index()
    {
        return redirect()->route('reports.month-wise');
    }

    /**
     * Resolve start and end ISO dates (Y-m-d) for the current calendar month in hospital timezone.
     *
     * @return array{0: string, 1: string, 2: Carbon}
     */
    protected function currentMonthWindow(): array
    {
        $now = Carbon::now(config('app.timezone') ?: 'Asia/Kolkata');

        return [
            $now->copy()->startOfMonth()->toDateString(),
            $now->copy()->endOfMonth()->toDateString(),
            $now,
        ];
    }

    /**
     * SQL expression resolving an obstetric admission's effective birth date & time:
     * earliest newborn birth_at, falling back to procedure_at, then admission_at.
     */
    protected function effectiveBirthOrderSql(): string
    {
        return 'COALESCE((SELECT MIN(birth_at) FROM newborns WHERE newborns.admission_id = admissions.id AND newborns.birth_at IS NOT NULL), procedure_at, admission_at)';
    }

    /**
     * Constrain an obstetric query by newborn birth_at, falling back to procedure_at
     * or admission_at only when no newborn birth_at timestamp is recorded.
     */
    protected function applyEffectiveBirthDateBounds(Builder $query, ?string $dateFrom, ?string $dateTo): void
    {
        if (!$dateFrom && !$dateTo) {
            return;
        }

        $query->where(function (Builder $q) use ($dateFrom, $dateTo) {
            $q->whereHas('newborns', function (Builder $nb) use ($dateFrom, $dateTo) {
                $nb->whereNotNull('birth_at');
                $this->applyDateBounds($nb, 'birth_at', $dateFrom, $dateTo);
            })->orWhere(function (Builder $fallback) use ($dateFrom, $dateTo) {
                $fallback->whereDoesntHave('newborns', fn (Builder $nb) => $nb->whereNotNull('birth_at'))
                    ->where(function (Builder $dt) use ($dateFrom, $dateTo) {
                        $dt->where(function (Builder $proc) use ($dateFrom, $dateTo) {
                            $proc->whereNotNull('procedure_at');
                            $this->applyDateBounds($proc, 'procedure_at', $dateFrom, $dateTo);
                        })->orWhere(function (Builder $adm) use ($dateFrom, $dateTo) {
                            $adm->whereNull('procedure_at');
                            $this->applyDateBounds($adm, 'admission_at', $dateFrom, $dateTo);
                        });
                    });
            });
        });
    }

    /**
     * Resolve date-range filters with a current-month default when no explicit date or all-dates flag is passed.
     *
     * @return array{date_from: ?string, date_to: ?string, all_dates: bool}
     */
    protected function resolveDateRangeFilter(Request $request): array
    {
        if ($request->boolean('all_dates')) {
            return ['date_from' => null, 'date_to' => null, 'all_dates' => true];
        }

        if ($request->exists('date_from') || $request->exists('date_to')) {
            $dateFrom = trim((string) $request->input('date_from', ''));
            $dateTo = trim((string) $request->input('date_to', ''));

            if ($dateFrom === '' && $dateTo === '') {
                return ['date_from' => null, 'date_to' => null, 'all_dates' => true];
            }

            return [
                'date_from' => $dateFrom !== '' ? $dateFrom : null,
                'date_to' => $dateTo !== '' ? $dateTo : null,
                'all_dates' => false,
            ];
        }

        [$monthStart, $monthEnd] = $this->currentMonthWindow();

        return [
            'date_from' => $monthStart,
            'date_to' => $monthEnd,
            'all_dates' => false,
        ];
    }

    /**
     * Apply inclusive date_from / date_to constraints on the given model column.
     */
    protected function applyDateBounds(Builder $query, string $column, ?string $dateFrom, ?string $dateTo): void
    {
        if ($dateFrom) {
            $from = trim($dateFrom);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
                $query->where($column, '>=', "{$from} 00:00:00");
            } else {
                $query->whereDate($column, '>=', $from);
            }
        }
        if ($dateTo) {
            $to = trim($dateTo);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
                $query->where($column, '<=', "{$to} 23:59:59");
            } else {
                $query->whereDate($column, '<=', $to);
            }
        }
    }

    /**
     * Complete Hospital Report (Executive Abstract + Detailed Case Register)
     */
    public function complete(
        Request $request,
        CompleteReportService $reportService,
        DocumentPackPdfService $pdfService
    ) {
        $dateRange = $this->resolveDateRangeFilter($request);
        $dateFrom = $dateRange['date_from'];
        $dateTo = $dateRange['date_to'];
        $allDates = $dateRange['all_dates'];

        $viewMode = strtolower(trim((string) $request->input('view', 'both')));
        if (!in_array($viewMode, ['both', 'abstract', 'detailed'], true)) {
            $viewMode = 'both';
        }

        $section = strtolower(trim((string) $request->input('section', 'all')));
        $allowedSections = ['all', 'discharged', 'active', 'cancelled', 'delivery', 'surgical', 'medical', 'observation'];
        if (!in_array($section, $allowedSections, true)) {
            $section = 'all';
        }

        $sortDir = strtolower(trim((string) $request->input('sort_dir', 'asc'))) === 'desc' ? 'desc' : 'asc';

        $query = Admission::query()
            ->with('newborns')
            ->orderBy('admission_at', $sortDir)
            ->orderBy('id', $sortDir);

        $this->applyDateBounds($query, 'admission_at', $dateFrom, $dateTo);
        $this->applyCommonRegisterFilters($query, $request);

        // Obstetric / birth-date cohort (filtered by newborns.birth_at -> procedure_at -> admission_at)
        $obstetricQuery = Admission::query()
            ->where(function (Builder $q) {
                $q->where('surgery_type', Admission::WORKFLOW_DELIVERY)
                    ->orWhereHas('newborns');
            })
            ->with('newborns')
            ->orderByRaw($this->effectiveBirthOrderSql() . ' DESC')
            ->orderByDesc('id');
        $this->applyEffectiveBirthDateBounds($obstetricQuery, $dateFrom, $dateTo);
        $this->applyCommonRegisterFilters($obstetricQuery, $request);

        [, , $now] = $this->currentMonthWindow();
        $todayIso = $now->toDateString();
        $censusDate = (!$allDates && $dateTo && $dateTo < $todayIso) ? $dateTo : $todayIso;

        $allMatches = $this->enrichDayAdmissions($query->get(), $censusDate);
        $obstetricMatches = $this->enrichDayAdmissions($obstetricQuery->get(), $censusDate);
        $reportData = $reportService->build($allMatches, $dateFrom, $dateTo, $allDates, $obstetricMatches);
        $detailRecords = $reportService->filterDetailSlice($allMatches, $section);

        $periodLabel = ($dateFrom || $dateTo)
            ? trim(($dateFrom ? Carbon::parse($dateFrom)->format('d.m.Y') : 'Start') . ' to ' . ($dateTo ? Carbon::parse($dateTo)->format('d.m.Y') : 'End'))
            : 'All Historical Dates';

        $exportFormat = strtolower(trim((string) $request->input('export', '')));
        if ($exportFormat === 'csv') {
            return $this->exportCompleteCsv(
                $reportData,
                $detailRecords,
                $viewMode,
                $section,
                $periodLabel
            );
        }

        if (in_array($exportFormat, ['pdf', 'image'], true)) {
            $rangeSlug = ($dateFrom || $dateTo) ? trim(($dateFrom ?: 'start') . '_to_' . ($dateTo ?: 'end')) : 'all';
            $modeTitle = match ($viewMode) {
                'abstract' => 'Abstract Report',
                'detailed' => 'Detailed Report',
                default => 'Complete Report (Abstract & Detailed)',
            };

            return $this->streamPlaywrightReport(
                'pdf.complete-report-image',
                [
                    'metrics' => $reportData['metrics'],
                    'abstract' => $reportData['abstract'],
                    'records' => $detailRecords,
                    'viewMode' => $viewMode,
                    'section' => $section,
                    'filters' => [
                        'search' => trim((string) $request->input('search', '')),
                        'surgery_type' => trim((string) $request->input('surgery_type', '')),
                        'format' => trim((string) $request->input('format', '')),
                        'consultant' => trim((string) $request->input('consultant', '')),
                        'payment_mode' => trim((string) $request->input('payment_mode', '')),
                        'date_from' => $dateFrom ?? '',
                        'date_to' => $dateTo ?? '',
                        'all_dates' => $allDates,
                    ],
                    'periodLabel' => $periodLabel,
                ],
                "complete_report_{$viewMode}_{$rangeSlug}",
                "GURU HOSPITAL — {$modeTitle} ({$periodLabel})",
                $exportFormat,
                $pdfService
            );
        }

        $perPage = (int) $request->input('per_page', 25);
        if ($perPage < 5 || $perPage > 250) {
            $perPage = 25;
        }
        $currentPage = max(1, (int) $request->input('page', 1));
        $totalDetail = $detailRecords->count();
        $sliced = $detailRecords->forPage($currentPage, $perPage)->values();

        $records = new \Illuminate\Pagination\LengthAwarePaginator(
            $sliced,
            $totalDetail,
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'surgery_type' => trim((string) $request->input('surgery_type', '')),
            'format' => trim((string) $request->input('format', '')),
            'consultant' => trim((string) $request->input('consultant', '')),
            'payment_mode' => trim((string) $request->input('payment_mode', '')),
            'date_from' => $dateFrom ?? '',
            'date_to' => $dateTo ?? '',
            'all_dates' => $allDates,
            'view' => $viewMode,
            'section' => $section,
            'sort_dir' => $sortDir,
            'per_page' => $perPage,
        ];

        $clinicalStaff = ClinicalStaff::cachedActive();

        return Inertia::render('Reports/CompleteReport', [
            'metrics' => $reportData['metrics'],
            'abstract' => $reportData['abstract'],
            'records' => $records,
            'sectionCounts' => [
                'all' => $allMatches->count(),
                'discharged' => $reportData['metrics']['discharged_count'],
                'active' => $reportData['metrics']['active_in_ward'],
                'cancelled' => $reportData['metrics']['cancelled_count'],
                'delivery' => $allMatches->where('surgery_type', Admission::WORKFLOW_DELIVERY)->count(),
                'surgical' => $reportData['metrics']['surgical_count'],
                'medical' => $reportData['metrics']['medical_count'],
                'observation' => $reportData['metrics']['observation_count'],
            ],
            'periodLabel' => $periodLabel,
            'filters' => $filters,
            'clinicalStaff' => $clinicalStaff,
        ]);
    }

    /**
     * CSV Exporter for Complete Report (Abstract Summary + Detailed Case Register).
     */
    protected function exportCompleteCsv(
        array $reportData,
        $detailRecords,
        string $viewMode,
        string $section,
        string $periodLabel
    ): StreamedResponse {
        $filename = "complete_report_{$viewMode}_" . date('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($reportData, $detailRecords, $viewMode, $section, $periodLabel) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, CsvSanitizer::row(['GURU HOSPITAL — COMPLETE REPORT', $periodLabel, 'Mode: ' . strtoupper($viewMode)]));
            fputcsv($handle, CsvSanitizer::row(['Generated At', now('Asia/Kolkata')->format('d.m.Y h:i A') . ' IST']));
            fputcsv($handle, []);

            if ($viewMode !== 'detailed') {
                $m = $reportData['metrics'];
                $abs = $reportData['abstract'];

                fputcsv($handle, CsvSanitizer::row(['=== PART A: EXECUTIVE ABSTRACT ===']));
                fputcsv($handle, CsvSanitizer::row(['KPI', 'Value']));
                fputcsv($handle, CsvSanitizer::row(['Total Admissions (Cohort)', $m['total_cases']]));
                fputcsv($handle, CsvSanitizer::row(['Discharged', $m['discharged_count']]));
                fputcsv($handle, CsvSanitizer::row(['Active In-Ward', $m['active_in_ward']]));
                fputcsv($handle, CsvSanitizer::row(['Cancelled / Not Willing', $m['cancelled_count']]));
                fputcsv($handle, CsvSanitizer::row(['Discharge At Request', $m['at_request_count']]));
                fputcsv($handle, CsvSanitizer::row(['Total Deliveries', $m['delivery_count']]));
                fputcsv($handle, CsvSanitizer::row(['Total Births (Newborns)', $m['babies_total']]));
                fputcsv($handle, CsvSanitizer::row(['Male / Female / Other Babies', "{$m['babies_male']} / {$m['babies_female']} / {$m['babies_other']}"]));
                fputcsv($handle, CsvSanitizer::row(['Multiple Births (Twins+)', $m['multiple_births_count']]));
                fputcsv($handle, CsvSanitizer::row(['Average Birth Weight (kg)', $m['avg_birth_weight_kg']]));
                fputcsv($handle, CsvSanitizer::row(['Average Length of Stay (Days)', $m['avg_stay_days']]));
                fputcsv($handle, CsvSanitizer::row(['Insurance / Cash Cases', "{$m['insurance_count']} / {$m['cash_count']}"]));
                fputcsv($handle, CsvSanitizer::row(['MRD Signed / ICD Coded', "{$m['mrd_signed_count']} / {$m['icd_coded_count']}"]));
                fputcsv($handle, []);

                fputcsv($handle, CsvSanitizer::row(['SURGERY TYPE / WORKFLOW BREAKDOWN', 'Total', '% Share', 'Discharged', 'Active', 'Cancelled']));
                foreach ($abs['workflows'] as $row) {
                    fputcsv($handle, CsvSanitizer::row([$row['label'], $row['total'], $row['pct'] . '%', $row['discharged'], $row['active'], $row['cancelled']]));
                }
                fputcsv($handle, []);

                fputcsv($handle, CsvSanitizer::row(['PROCEDURE / SURGERY DONE SUMMARY', 'Surgery Type / Workflow', 'Total', '% Share', 'Discharged', 'Active', 'Cancelled']));
                foreach ($abs['procedures'] ?? [] as $row) {
                    fputcsv($handle, CsvSanitizer::row([
                        $row['name'], $row['surgery_type_label'], $row['total'], $row['pct'] . '%',
                        $row['discharged'], $row['active'], $row['cancelled'],
                    ]));
                }
                fputcsv($handle, []);

                $delSum = $abs['delivery_summary'] ?? [];
                fputcsv($handle, CsvSanitizer::row(['DELIVERY & OBSTETRIC CATEGORY SUMMARY', 'Total', 'LSCS', 'Normal', 'MTP', 'Other Mode', 'Twins', 'Babies']));
                foreach ($delSum['categories'] ?? [] as $row) {
                    fputcsv($handle, CsvSanitizer::row([
                        $row['label'], $row['total'], $row['lscs'], $row['normal'],
                        $row['mtp'], $row['other_mode'], $row['twins'], $row['babies'],
                    ]));
                }
                fputcsv($handle, []);

                fputcsv($handle, CsvSanitizer::row(['DISCHARGE SUMMARY FORMAT BREAKDOWN', 'Total', '% Share']));
                foreach ($abs['formats'] as $row) {
                    fputcsv($handle, CsvSanitizer::row([$row['label'], $row['total'], $row['pct'] . '%']));
                }
                fputcsv($handle, []);

                fputcsv($handle, CsvSanitizer::row(['PAYMENT / INSURANCE BREAKDOWN', 'Total', '% Share']));
                foreach ($abs['payments'] as $row) {
                    fputcsv($handle, CsvSanitizer::row([$row['label'], $row['total'], $row['pct'] . '%']));
                }
                fputcsv($handle, []);

                fputcsv($handle, CsvSanitizer::row(['DOCUMENT STATUS BREAKDOWN', 'Total', '% Share']));
                foreach ($abs['statuses'] as $row) {
                    fputcsv($handle, CsvSanitizer::row([$row['label'], $row['total'], $row['pct'] . '%']));
                }
                fputcsv($handle, []);

                fputcsv($handle, CsvSanitizer::row(['CONSULTANT / DOCTOR WORKLOAD', 'Total', 'Delivery', 'Surgical', 'Urology', 'Medical', 'Observation', 'Discharged', 'Active', 'Cancelled']));
                foreach ($abs['consultants'] as $row) {
                    fputcsv($handle, CsvSanitizer::row([
                        $row['name'], $row['total'], $row['delivery'], $row['surgical'], $row['urology'] ?? 0,
                        $row['medical'], $row['observation'], $row['discharged'], $row['active'], $row['cancelled'],
                    ]));
                }
                fputcsv($handle, []);

                fputcsv($handle, CsvSanitizer::row([strtoupper($abs['trends']['label']), 'Admissions', 'Discharged', 'Active', 'Cancelled', 'Deliveries', 'Surgeries', 'Medical', 'Observation']));
                foreach ($abs['trends']['rows'] as $row) {
                    fputcsv($handle, CsvSanitizer::row([
                        $row['label'], $row['admissions'], $row['discharged'], $row['active'],
                        $row['cancelled'], $row['deliveries'], $row['surgeries'], $row['medical'], $row['observation'],
                    ]));
                }
                fputcsv($handle, []);
            }

            if ($viewMode !== 'abstract') {
                fputcsv($handle, CsvSanitizer::row(['=== PART B: DETAILED CASE REGISTER ===', 'Section: ' . strtoupper($section), 'Rows: ' . $detailRecords->count()]));
                fputcsv($handle, CsvSanitizer::row([
                    'S.No', 'Patient Name', 'Age', 'Sex', 'Contact', 'UHID', 'IP No', 'MRD No',
                    'Admission Date', 'Discharge Date', 'Stay Status', 'Stay Days',
                    'Consultant', 'Department', 'Ward / Bed', 'Surgery Type / Workflow', 'Format', 'Payment / Insurance',
                    'Diagnosis', 'ICD Code', 'Procedure', 'Newborns',
                    'Admit Vitals', 'Discharge Vitals', 'Follow-Up / Review', 'MRD Incharge', 'Doc Status',
                ]));

                foreach ($detailRecords->values() as $idx => $adm) {
                    $stayStatus = $adm->isCancelled()
                        ? 'Cancelled'
                        : (empty($adm->discharge_at) ? 'Active In-Ward' : 'Discharged');
                    $babyParts = [];
                    foreach ($adm->newborns as $baby) {
                        $babyParts[] = trim(($baby->sex ?: 'Baby') . ($baby->birth_weight_kg ? ' ' . number_format((float) $baby->birth_weight_kg, 2) . 'kg' : ''));
                    }
                    $admitVitals = $this->formatVitalsText($adm->vital_bp, $adm->vital_pulse, $adm->vital_spo2);
                    $dischVitals = $this->formatVitalsText($adm->discharge_bp, $adm->discharge_pulse, $adm->discharge_spo2);
                    $followUp = implode(' | ', array_filter([
                        $adm->resolved_review_date ? 'Review: ' . $adm->resolved_review_date : null,
                        $adm->suture_removal_date ? 'Suture: ' . Carbon::parse($adm->suture_removal_date)->format('d.m.Y') : null,
                        $adm->stent_removal_date ? 'Stent: ' . Carbon::parse($adm->stent_removal_date)->format('d.m.Y') : null,
                    ]));

                    fputcsv($handle, CsvSanitizer::row([
                        $idx + 1,
                        $adm->patient_name,
                        $adm->age,
                        $adm->sex,
                        $adm->contact,
                        $adm->uhid,
                        $adm->ip_no,
                        $adm->resolved_mrd_no,
                        $adm->admission_at ? Carbon::parse($adm->admission_at)->format('d.m.Y h:i A') : '',
                        $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('d.m.Y h:i A') : '',
                        $stayStatus,
                        $adm->isCancelled() ? '' : $adm->stay_days,
                        $adm->consultant,
                        $adm->department,
                        $adm->ward_room_no,
                        CompleteReportService::workflowLabel((string) $adm->surgery_type),
                        Admission::formatDisplayLabel($adm->format),
                        $adm->payment_summary,
                        $adm->diagnosis,
                        $adm->icd_code,
                        $adm->procedure_done ?: $adm->procedure_name,
                        implode('; ', $babyParts),
                        $admitVitals,
                        $dischVitals,
                        $followUp,
                        $adm->mrd_incharge_name,
                        $adm->status,
                    ]));
                }

                if (in_array($section, ['all', 'delivery'], true)) {
                    $abs = $reportData['abstract'];
                    $deliveryRows = $abs['delivery_rows'] ?? [];
                    $birthRows = $abs['birth_rows'] ?? [];

                    fputcsv($handle, []);
                    fputcsv($handle, CsvSanitizer::row(['=== PART C: DELIVERY REPORT (PRIMI / G2-G5 / MTP / TWINS) ===', 'Rows: ' . count($deliveryRows)]));
                    fputcsv($handle, CsvSanitizer::row([
                        'S.No', 'Mother Name', 'Age', 'UHID', 'IP No', 'MRD No', 'Contact',
                        'Admission Date', 'Delivery Date', 'Discharge Date',
                        'Category', 'Delivery Mode', 'Twins', 'Babies Count',
                        'Diagnosis', 'Procedure Done', 'Obstetrician', 'Pediatrician', 'Status',
                    ]));
                    foreach ($deliveryRows as $idx => $dr) {
                        fputcsv($handle, CsvSanitizer::row([
                            $idx + 1,
                            $dr['patient_name'],
                            $dr['age'],
                            $dr['uhid'],
                            $dr['ip_no'],
                            $dr['mrd_no'],
                            $dr['contact'],
                            $dr['admission_at'] ? Carbon::parse($dr['admission_at'])->format('d.m.Y h:i A') : '',
                            $dr['delivery_at'] ? Carbon::parse($dr['delivery_at'])->format('d.m.Y h:i A') : '',
                            $dr['discharge_at'] ? Carbon::parse($dr['discharge_at'])->format('d.m.Y h:i A') : '',
                            $dr['category_label'],
                            $dr['delivery_mode_label'],
                            $dr['is_twins'] ? 'Yes' : 'No',
                            $dr['babies_count'],
                            $dr['diagnosis'],
                            $dr['procedure_done'],
                            $dr['doctor'],
                            $dr['pediatrician'],
                            $dr['cancelled'] ? 'Cancelled' : $dr['status'],
                        ]));
                    }

                    fputcsv($handle, []);
                    fputcsv($handle, CsvSanitizer::row(['=== PART D: BIRTH DETAILS REGISTER (NEWBORN LIST) ===', 'Rows: ' . count($birthRows)]));
                    fputcsv($handle, CsvSanitizer::row([
                        'S.No', 'Baby Sex', 'Birth Date & Time', 'Birth Weight (kg)', 'Discharge Weight (kg)',
                        'APGAR 1 Min', 'APGAR 5 Min', 'Birth Vaccines', 'Neonatal Care', 'Notes',
                        'Mother Name', 'Mother Age', 'UHID', 'IP No', 'MRD No', 'Contact',
                        'Category', 'Delivery Mode', 'Twins', 'Obstetrician', 'Pediatrician',
                    ]));
                    foreach ($birthRows as $idx => $br) {
                        fputcsv($handle, CsvSanitizer::row([
                            $idx + 1,
                            $br['sex_label'],
                            $br['birth_at'] ? Carbon::parse($br['birth_at'])->format('d.m.Y h:i A') : '',
                            $br['birth_weight_kg'] !== null ? number_format((float) $br['birth_weight_kg'], 2) : '',
                            $br['discharge_weight_kg'] !== null ? number_format((float) $br['discharge_weight_kg'], 2) : '',
                            $br['apgar_1_min'],
                            $br['apgar_5_min'],
                            $br['birth_vaccines_text'],
                            $br['neonatal_care'],
                            $br['notes'],
                            $br['mother_name'],
                            $br['mother_age'],
                            $br['uhid'],
                            $br['ip_no'],
                            $br['mrd_no'],
                            $br['contact'],
                            $br['category_label'],
                            $br['delivery_mode_label'],
                            $br['is_twins'] ? 'Yes' : 'No',
                            $br['doctor'],
                            $br['pediatrician'],
                        ]));
                    }
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Day Wise / Complete Daily Clinical Register Report
     * Covers: 1. Admissions, 2. Discharges, 3. Inpatients (Active Census)
     */
    public function day(Request $request, DocumentPackPdfService $pdfService)
    {
        $allDates = $request->boolean('all_dates') || $request->input('date') === 'all';
        $explicitDay = (!$allDates && $request->filled('date')) ? trim((string) $request->input('date')) : '';

        if ($allDates) {
            $dateFrom = null;
            $dateTo = null;
            $selectedDate = '';
        } elseif ($explicitDay !== '') {
            $dateFrom = null;
            $dateTo = null;
            $selectedDate = $explicitDay;
        } else {
            $range = $this->resolveDateRangeFilter($request);
            $dateFrom = $range['date_from'];
            $dateTo = $range['date_to'];
            $allDates = $range['all_dates'];
            $selectedDate = '';
        }

        $dateBasis = (string) $request->input('date_basis', 'any');
        if (!in_array($dateBasis, ['any', 'admission', 'procedure', 'discharge'], true)) {
            $dateBasis = 'any';
        }

        $section = (string) $request->input('section', 'all');
        if (!in_array($section, ['all', 'admissions', 'discharges', 'inpatients'], true)) {
            $section = 'all';
        }

        $search = trim((string) $request->input('search'));
        $workflow = (string) $request->input('surgery_type', '');
        $format = (string) $request->input('format', '');
        $surgeon = (string) $request->input('surgeon', '');

        $applyCommonFilters = function ($q) use ($search, $workflow, $format, $surgeon) {
            if ($search !== '') {
                $q->filterSearch($search, true);
            }
            if ($workflow !== '') {
                $q->where('surgery_type', $workflow);
            }
            if ($format !== '') {
                $q->where('format', $format);
            }
            if ($surgeon !== '') {
                $q->where(function ($sub) use ($surgeon) {
                    $sub->where('surgeon', 'like', "%{$surgeon}%")
                        ->orWhere('assisted_surgeon', 'like', "%{$surgeon}%")
                        ->orWhere('consultant', 'like', "%{$surgeon}%");
                });
            }
        };

        $applyDateWindow = function ($q, array $columns) use ($allDates, $dateFrom, $dateTo, $selectedDate) {
            if ($dateFrom || $dateTo) {
                $q->where(function ($outer) use ($columns, $dateFrom, $dateTo) {
                    foreach ($columns as $col) {
                        $outer->orWhere(function ($sub) use ($col, $dateFrom, $dateTo) {
                            if ($dateFrom) {
                                $sub->whereDate($col, '>=', $dateFrom);
                            }
                            if ($dateTo) {
                                $sub->whereDate($col, '<=', $dateTo);
                            }
                        });
                    }
                });
            } elseif (!$allDates && $selectedDate !== '') {
                $q->where(function ($outer) use ($columns, $selectedDate) {
                    foreach ($columns as $col) {
                        $outer->orWhereDate($col, $selectedDate);
                    }
                });
            }
        };

        // Combined operative/day register query preserved for date-basis filtering & pagination compatibility
        $query = Admission::query()
            ->with('newborns')
            ->latest('admission_at')
            ->latest('id');

        $dateColumns = match ($dateBasis) {
            'admission' => ['admission_at'],
            'procedure' => ['procedure_at'],
            'discharge' => ['discharge_at'],
            default => ['admission_at', 'procedure_at', 'discharge_at'],
        };

        $applyDateWindow($query, $dateColumns);
        $applyCommonFilters($query);

        // 1. Admissions in selected period
        $admissionsQuery = Admission::query()
            ->with('newborns')
            ->latest('admission_at')
            ->latest('id');
        $applyDateWindow($admissionsQuery, ['admission_at']);
        $applyCommonFilters($admissionsQuery);

        // 2. Discharges in selected period
        $dischargesQuery = Admission::query()
            ->with('newborns')
            ->whereNotNull('discharge_at')
            ->latest('discharge_at')
            ->latest('id');
        $applyDateWindow($dischargesQuery, ['discharge_at']);
        $applyCommonFilters($dischargesQuery);

        // 3. Active Inpatients (ward census as of selected/end date, or live in-admission when All Dates)
        [, , $now] = $this->currentMonthWindow();
        $censusDate = (!$allDates && ($dateTo || $selectedDate !== ''))
            ? ($dateTo ?: $selectedDate)
            : $now->toDateString();

        $inpatientsQuery = Admission::query()
            ->with('newborns')
            ->where(function ($q) {
                $q->whereNull('format')
                    ->orWhere('format', '!=', Admission::FORMAT_CANCELLED);
            })
            ->latest('admission_at')
            ->latest('id');
        $applyCommonFilters($inpatientsQuery);
        if ($allDates) {
            $inpatientsQuery->whereNull('discharge_at');
        } else {
            $inpatientsQuery
                ->whereDate('admission_at', '<=', $censusDate)
                ->where(function ($q) use ($censusDate) {
                    $q->whereNull('discharge_at')
                        ->orWhereDate('discharge_at', '>', $censusDate);
                });
        }

        $admissionsList = $this->enrichDayAdmissions($admissionsQuery->get(), $censusDate);
        $dischargesList = $this->enrichDayAdmissions($dischargesQuery->get(), $censusDate);
        $inpatientsList = $this->enrichDayAdmissions($inpatientsQuery->get(), $censusDate);
        $allMatches = $this->enrichDayAdmissions((clone $query)->get(), $censusDate);

        $sections = [
            'admissions' => $admissionsList->values(),
            'discharges' => $dischargesList->values(),
            'inpatients' => $inpatientsList->values(),
        ];

        if ($request->input('export') === 'csv') {
            $label = $allDates
                ? 'all_dates'
                : (($dateFrom || $dateTo) ? trim(($dateFrom ?: 'start') . '_to_' . ($dateTo ?: 'end')) : $selectedDate);
            return $this->exportDayCsv($sections, $section, $label);
        }

        $deliveries = $allMatches->filter(fn($a) => $a->surgery_type === 'delivery' || $a->newborns->isNotEmpty());
        $censusDeliveries = $inpatientsList->merge($admissionsList)->merge($dischargesList)
            ->unique('id')
            ->filter(fn($a) => $a->surgery_type === 'delivery' || $a->newborns->isNotEmpty());

        $metrics = [
            'total_cases' => $allMatches->count(),
            'admissions_count' => $admissionsList->count(),
            'discharges_section_count' => $dischargesList->count(),
            'inpatients_count' => $inpatientsList->count(),
            'census_date' => $censusDate,
            'surgeries_count' => $allMatches->whereIn('surgery_type', Admission::SURGICAL_WORKFLOWS)->count(),
            'deliveries_count' => $deliveries->count(),
            'babies_count' => $deliveries->flatMap->newborns->count(),
            'census_deliveries_count' => $censusDeliveries->count(),
            'census_babies_count' => $censusDeliveries->flatMap->newborns->count(),
            'medical_count' => $allMatches->where('surgery_type', Admission::WORKFLOW_MEDICAL)->count(),
            'observation_count' => $allMatches->where('surgery_type', Admission::WORKFLOW_OBSERVATION)->count(),
            'discharges_count' => $dischargesList->count(),
        ];

        if (in_array($request->input('export'), ['image', 'pdf'], true)) {
            $exportFormat = (string) $request->input('export');
            $label = $allDates
                ? 'all_dates'
                : (($dateFrom || $dateTo) ? trim(($dateFrom ?: 'start') . '_to_' . ($dateTo ?: 'end')) : $selectedDate);
            $periodLabel = $allDates
                ? 'All Dates (Live Ward Census)'
                : (($dateFrom || $dateTo)
                    ? trim(($dateFrom ? Carbon::parse($dateFrom)->format('d.m.Y') : 'Start') . ' to ' . ($dateTo ? Carbon::parse($dateTo)->format('d.m.Y') : 'End'))
                    : 'Date: ' . Carbon::parse($selectedDate)->format('d.m.Y'));
            $sectionLabel = match ($section) {
                'admissions' => '1. Admissions Only',
                'discharges' => '2. Discharges Only',
                'inpatients' => '3. Inpatients Census Only',
                default => 'Complete Daily Register (Admissions • Discharges • Inpatients)',
            };

            return $this->streamPlaywrightReport(
                'pdf.day-report-image',
                [
                    'sections' => $sections,
                    'sectionFilter' => $section,
                    'records' => $allMatches,
                    'metrics' => $metrics,
                    'periodLabel' => $periodLabel,
                    'basisLabel' => $sectionLabel,
                ],
                "day_report_{$label}",
                "GURU HOSPITAL — Day Report ({$periodLabel})",
                $exportFormat,
                $pdfService
            );
        }

        $perPage = (int) $request->input('per_page', 50);
        if ($perPage < 5 || $perPage > 200) {
            $perPage = 50;
        }

        $records = $query->paginate($perPage)->withQueryString();
        $this->enrichDayAdmissions($records->getCollection(), $censusDate);

        $filters = [
            'date' => $selectedDate,
            'date_from' => $dateFrom ?: '',
            'date_to' => $dateTo ?: '',
            'date_basis' => $dateBasis,
            'section' => $section,
            'all_dates' => $allDates,
            'search' => $request->input('search', ''),
            'surgery_type' => $request->input('surgery_type', ''),
            'format' => $request->input('format', ''),
            'surgeon' => $request->input('surgeon', ''),
            'per_page' => $perPage,
        ];

        $clinicalStaff = ClinicalStaff::cachedActive();

        return Inertia::render('Reports/DayReport', compact('records', 'sections', 'metrics', 'filters', 'clinicalStaff'));
    }

    /**
     * Attach computed MRD, payment summary, review date, and stay-day counts for Day Report views and exports.
     */
    protected function enrichDayAdmissions($collection, string $censusDate)
    {
        $censusEnd = Carbon::parse($censusDate)->startOfDay();

        return $collection->each(function (Admission $adm) use ($censusEnd) {
            $adm->append(['resolved_mrd_no', 'payment_summary']);

            if ($adm->admission_at) {
                $admitDay = Carbon::parse($adm->admission_at)->startOfDay();
                $dischDay = $adm->discharge_at ? Carbon::parse($adm->discharge_at)->startOfDay() : null;
                $adm->setAttribute(
                    'stay_days',
                    $dischDay
                    ? max(1, (int) $admitDay->diffInDays($dischDay))
                    : max(1, (int) $admitDay->diffInDays($censusEnd) + 1)
                );
                $adm->setAttribute(
                    'census_stay_days',
                    $admitDay->lte($censusEnd) ? max(1, (int) $admitDay->diffInDays($censusEnd) + 1) : 1
                );
            } else {
                $adm->setAttribute('stay_days', null);
                $adm->setAttribute('census_stay_days', null);
            }

            $review = $adm->formatted_advice_and_review;
            $adm->setAttribute('resolved_review_date', $review['review_date'] ?? null);
        });
    }

    /**
     * MRD Report (Medical Records Department Register)
     */
    public function mrd(Request $request, DocumentPackPdfService $pdfService)
    {
        $query = Admission::query()
            ->latest('discharge_at')
            ->latest('admission_at')
            ->latest('id');

        $dateRange = $this->resolveDateRangeFilter($request);
        $dateFrom = $dateRange['date_from'];
        $dateTo = $dateRange['date_to'];
        $allDates = $dateRange['all_dates'];
        $dateField = $request->input('date_basis') === 'discharge' ? 'discharge_at' : 'admission_at';

        $this->applyDateBounds($query, $dateField, $dateFrom, $dateTo);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('patient_name', 'like', "%{$search}%")
                    ->orWhere('uhid', 'like', "%{$search}%")
                    ->orWhere('ip_no', 'like', "%{$search}%")
                    ->orWhere('mrd_no', 'like', "%{$search}%")
                    ->orWhere('icd_code', 'like', "%{$search}%")
                    ->orWhere('diagnosis', 'like', "%{$search}%")
                    ->orWhere('consultant', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhere('procedure_done', 'like', "%{$search}%")
                    ->orWhere('procedure_name', 'like', "%{$search}%")
                    ->orWhere('mrd_incharge_name', 'like', "%{$search}%");
            });
        }

        if ($paymentMode = $request->input('payment_mode')) {
            if (strtolower((string) $paymentMode) === 'insurance') {
                $query->where(function ($q) {
                    $q->where('payment_mode', 'insurance')
                        ->orWhereIn('format', ['cmchistn', 'private']);
                });
            } elseif (strtolower((string) $paymentMode) === 'cash') {
                $query->where(function ($q) {
                    $q->whereNull('payment_mode')
                        ->orWhereIn('payment_mode', ['cash', 'self', 'Cash', 'Self']);
                });
            }
        }

        if ($workflow = $request->input('surgery_type')) {
            $query->where('surgery_type', $workflow);
        }

        if ($format = $request->input('format')) {
            $query->where('format', $format);
        }

        if ($status = $request->input('status')) {
            $normalizedStatus = $status === 'returned' ? 'returned_for_correction' : $status;
            $query->where('status', $normalizedStatus);
        }

        if ($handoverStatus = $request->input('handover_status')) {
            if ($handoverStatus === 'signed') {
                $query->whereNotNull('mrd_incharge_name')->where('mrd_incharge_name', '!=', '');
            } elseif ($handoverStatus === 'pending') {
                $query->where(function ($q) {
                    $q->whereNull('mrd_incharge_name')->orWhere('mrd_incharge_name', '');
                });
            }
        }

        if ($icdStatus = $request->input('icd_status')) {
            if ($icdStatus === 'coded') {
                $query->whereNotNull('icd_code')->where('icd_code', '!=', '');
            } elseif ($icdStatus === 'uncoded') {
                $query->where(function ($q) {
                    $q->whereNull('icd_code')->orWhere('icd_code', '');
                });
            }
        }

        if ($request->input('export') === 'csv') {
            return $this->exportMrdCsv($query->get());
        }

        $allMatches = (clone $query)->get();
        $insuranceCount = $allMatches->filter(fn($a) => $a->isInsurance() || in_array($a->format, ['cmchistn', 'private'], true))->count();

        $metrics = [
            'total_files' => $allMatches->count(),
            'discharged_count' => $allMatches->filter(fn($a) => !empty($a->discharge_at))->count(),
            'icd_coded_count' => $allMatches->filter(fn($a) => trim((string) $a->icd_code) !== '')->count(),
            'mrd_signed_count' => $allMatches->filter(fn($a) => trim((string) $a->mrd_incharge_name) !== '')->count(),
            'generated_count' => $allMatches->where('status', 'generated')->count(),
            'insurance_count' => $insuranceCount,
            'cash_count' => $allMatches->count() - $insuranceCount,
        ];

        if (in_array($request->input('export'), ['image', 'pdf'], true)) {
            $exportFormat = (string) $request->input('export');
            $periodLabel = ($dateFrom || $dateTo)
                ? trim(($dateFrom ? Carbon::parse($dateFrom)->format('d.m.Y') : 'Start') . ' to ' . ($dateTo ? Carbon::parse($dateTo)->format('d.m.Y') : 'End'))
                : 'All MRD Records';
            $rangeSlug = ($dateFrom || $dateTo) ? trim(($dateFrom ?: 'start') . '_to_' . ($dateTo ?: 'end')) : 'all';

            return $this->streamPlaywrightReport(
                'pdf.mrd-report-image',
                [
                    'records' => $allMatches,
                    'metrics' => $metrics,
                    'periodLabel' => $periodLabel,
                ],
                "mrd_report_{$rangeSlug}",
                "GURU HOSPITAL — MRD Report ({$periodLabel})",
                $exportFormat,
                $pdfService
            );
        }

        $perPage = (int) $request->input('per_page', 200);
        if ($perPage < 5 || $perPage > 250) {
            $perPage = 200;
        }

        $records = $query->paginate($perPage)->withQueryString();
        $records->through(function (Admission $adm) {
            return $adm->append(['resolved_mrd_no', 'payment_summary']);
        });
        $filters = $request->only([
            'date_basis', 'search', 'payment_mode',
            'surgery_type', 'format', 'status', 'handover_status', 'icd_status', 'per_page',
        ]);
        $filters['date_from'] = $dateFrom ?? '';
        $filters['date_to'] = $dateTo ?? '';
        $filters['all_dates'] = $allDates;
        $filters['date_basis'] = $request->input('date_basis', 'admission');
        $filters['per_page'] = $perPage;

        return Inertia::render('Reports/MrdReport', compact('records', 'metrics', 'filters'));
    }

    /**
     * 1. Birth Report
     */
    public function birth(Request $request, DocumentPackPdfService $pdfService)
    {
        $query = Admission::query()
            ->where(function ($q) {
                $q->where('surgery_type', 'delivery')
                    ->orWhereHas('newborns');
            })
            ->with('newborns')
            ->orderByRaw($this->effectiveBirthOrderSql() . ' DESC')
            ->orderByDesc('id');

        // Date range (defaults to current calendar month based on newborn birth_at, falling back to procedure_at/admission_at when birth_at is blank)
        $dateRange = $this->resolveDateRangeFilter($request);
        $dateFrom = $dateRange['date_from'];
        $dateTo = $dateRange['date_to'];
        $allDates = $dateRange['all_dates'];
        $this->applyEffectiveBirthDateBounds($query, $dateFrom, $dateTo);

        // Search
        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('patient_name', 'like', "%{$search}%")
                    ->orWhere('uhid', 'like', "%{$search}%")
                    ->orWhere('ip_no', 'like', "%{$search}%")
                    ->orWhere('procedure_name', 'like', "%{$search}%")
                    ->orWhere('procedure_done', 'like', "%{$search}%");
            });
        }

        // Delivery Type (LSCS, Normal, etc.)
        if ($deliveryType = $request->input('delivery_type')) {
            $query->where(function ($q) use ($deliveryType) {
                $q->where('procedure_name', 'like', "%{$deliveryType}%")
                    ->orWhere('procedure_done', 'like', "%{$deliveryType}%");
            });
        }

        // Doctor (Surgeon / Consultant / Pediatrician)
        if ($doctor = $request->input('doctor')) {
            $query->where(function ($q) use ($doctor) {
                $q->where('surgeon', 'like', "%{$doctor}%")
                    ->orWhere('assisted_surgeon', 'like', "%{$doctor}%")
                    ->orWhere('consultant', 'like', "%{$doctor}%")
                    ->orWhere('pediatrician_name', 'like', "%{$doctor}%");
            });
        }

        // Newborn gender filter
        if ($babySex = $request->input('baby_sex')) {
            $query->whereHas('newborns', function ($q) use ($babySex) {
                $q->whereRaw('LOWER(sex) = ?', [strtolower(trim((string) $babySex))]);
            });
        }

        // Handle CSV Export
        if ($request->input('export') === 'csv') {
            return $this->exportBirthCsv($query->get());
        }

        // Summary metrics
        $metricsQuery = clone $query;
        $allDeliveries = $metricsQuery->get();
        $totalDeliveries = $allDeliveries->count();

        $allNewborns = $allDeliveries->flatMap->newborns;
        $totalBabies = $allNewborns->count();
        $maleBabies = $allNewborns->filter(fn($b) => strtolower(trim((string) $b->sex)) === 'male')->count();
        $femaleBabies = $allNewborns->filter(fn($b) => strtolower(trim((string) $b->sex)) === 'female')->count();
        $avgWeightKg = $totalBabies > 0 ? round($allNewborns->whereNotNull('birth_weight_kg')->avg('birth_weight_kg'), 2) : 0;

        $lscsCount = $allDeliveries->filter(function ($a) {
            $proc = strtolower($a->procedure_done . ' ' . $a->procedure_name);
            return str_contains($proc, 'lscs') || str_contains($proc, 'caesarean') || str_contains($proc, 'cesarean');
        })->count();

        $normalCount = $allDeliveries->filter(function ($a) {
            $proc = strtolower($a->procedure_done . ' ' . $a->procedure_name);
            return str_contains($proc, 'normal') || str_contains($proc, 'vaginal') || str_contains($proc, 'ftnd');
        })->count();

        $metrics = [
            'total_deliveries' => $totalDeliveries,
            'total_babies' => $totalBabies,
            'male_babies' => $maleBabies,
            'female_babies' => $femaleBabies,
            'avg_weight_kg' => $avgWeightKg,
            'lscs_count' => $lscsCount,
            'normal_count' => $normalCount,
        ];

        $exportFormat = strtolower(trim((string) $request->input('export', '')));
        if (in_array($exportFormat, ['pdf', 'image'], true)) {
            $periodLabel = ($dateFrom || $dateTo)
                ? trim(($dateFrom ? Carbon::parse($dateFrom)->format('d.m.Y') : 'Start') . ' to ' . ($dateTo ? Carbon::parse($dateTo)->format('d.m.Y') : 'End'))
                : 'All Dates';

            return $this->streamPlaywrightReport(
                'pdf.birth-report-image',
                [
                    'deliveries' => $allDeliveries,
                    'metrics' => $metrics,
                    'filters' => [
                        'search' => trim((string) $request->input('search', '')),
                        'delivery_type' => trim((string) $request->input('delivery_type', '')),
                        'doctor' => trim((string) $request->input('doctor', '')),
                        'baby_sex' => trim((string) $request->input('baby_sex', '')),
                        'date_from' => $dateFrom ?? '',
                        'date_to' => $dateTo ?? '',
                        'all_dates' => $allDates,
                    ],
                    'periodLabel' => $periodLabel,
                ],
                'birth_report',
                "GURU HOSPITAL — Birth Report ({$periodLabel})",
                $exportFormat,
                $pdfService
            );
        }

        $perPage = (int) $request->input('per_page', 25);
        if ($perPage < 5 || $perPage > 200)
            $perPage = 25;

        $deliveries = $query->paginate($perPage)->withQueryString();
        $filters = $request->only(['search', 'delivery_type', 'doctor', 'baby_sex', 'per_page']);
        $filters['date_from'] = $dateFrom ?? '';
        $filters['date_to'] = $dateTo ?? '';
        $filters['all_dates'] = $allDates;
        $filters['per_page'] = $perPage;

        $clinicalStaff = ClinicalStaff::cachedActive();

        return Inertia::render('Reports/BirthReport', compact('deliveries', 'metrics', 'filters', 'clinicalStaff'));
    }

    /**
     * Delivery Report categorized by Primi, G2, G3, G4, G5 & MTP.
     */
    public function delivery(
        Request $request,
        DeliveryReportService $deliveryService,
        DocumentPackPdfService $pdfService
    ) {
        $filters = $request->only([
            'category',
            'delivery_mode',
            'date_basis',
            'year',
            'month',
            'date_from',
            'date_to',
            'all_dates',
            'doctor',
            'format',
            'search',
            'baby_sex',
        ]);

        $report = $deliveryService->buildReportData($filters);
        $export = strtolower(trim((string) $request->input('export', '')));

        if ($export === 'csv') {
            return $this->exportDeliveryCsv($report['rows']);
        }

        if ($export === 'month_csv') {
            return $this->exportDeliveryMonthWiseCsv(
                $report['monthlyBreakdown'],
                (string) ($report['filters']['year'] ?? 'all')
            );
        }

        if (in_array($export, ['pdf', 'image'], true)) {
            $dateFrom = $report['filters']['date_from'];
            $dateTo = $report['filters']['date_to'];
            $selectedMonth = $report['filters']['month'] ?? 'all';
            $selectedYear = $report['filters']['year'] ?? 'all';

            if ($selectedMonth !== 'all' && preg_match('/^\d{4}-\d{2}$/', (string) $selectedMonth)) {
                $periodLabel = Carbon::createFromFormat('Y-m', (string) $selectedMonth)->format('F Y');
            } elseif ($dateFrom || $dateTo) {
                $periodLabel = trim(($dateFrom ? Carbon::parse($dateFrom)->format('d.m.Y') : 'Start') . ' to ' . ($dateTo ? Carbon::parse($dateTo)->format('d.m.Y') : 'End'));
            } elseif ($selectedYear !== 'all') {
                $periodLabel = "Year {$selectedYear}";
            } else {
                $periodLabel = 'All Dates';
            }

            $catKey = $report['filters']['category'] ?? 'all';
            $categoryLabel = $catKey === 'all'
                ? 'All Categories (Primi • G2 • G3 • G4 • G5 • MTP • Twins)'
                : (DeliveryReportService::CATEGORY_LABELS[$catKey] ?? strtoupper((string) $catKey));

            return $this->streamPlaywrightReport(
                'pdf.delivery-report-image',
                [
                    'rows' => $report['rows'],
                    'categoryBreakdown' => $report['categoryBreakdown'],
                    'monthlyBreakdown' => $report['monthlyBreakdown'],
                    'twinsSummary' => $report['twinsSummary'],
                    'metrics' => $report['metrics'],
                    'filters' => $report['filters'],
                    'periodLabel' => $periodLabel,
                    'categoryLabel' => $categoryLabel,
                ],
                "delivery_report_{$catKey}",
                "GURU HOSPITAL — Delivery Report ({$categoryLabel})",
                $export,
                $pdfService
            );
        }

        return Inertia::render('Reports/DeliveryReport', $report);
    }

    /**
     * CSV Exporter for Month-Wise Delivery Breakdown (Primi, G2, G3, G4, G5, MTP & Twins).
     *
     * @param  array<int, array<string, mixed>>  $monthlyBreakdown
     */
    protected function exportDeliveryMonthWiseCsv(array $monthlyBreakdown, string $yearLabel = 'all'): StreamedResponse
    {
        $suffix = $yearLabel !== 'all' ? $yearLabel : 'all_years';
        $filename = "delivery_month_wise_{$suffix}_" . date('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($monthlyBreakdown) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, CsvSanitizer::row([
                'Month',
                'Total Cases',
                'Primi',
                'G2',
                'G3',
                'G4',
                'G5',
                'MTP',
                'Twins',
                'Unspecified',
                'LSCS',
                'Normal / FTND',
                'Sterilisation',
                'Total Babies',
                'Male Babies',
                'Female Babies',
            ]));

            foreach ($monthlyBreakdown as $m) {
                fputcsv($handle, CsvSanitizer::row([
                    $m['month_label'],
                    $m['total_cases'],
                    $m['primi_count'],
                    $m['g2_count'],
                    $m['g3_count'],
                    $m['g4_count'],
                    $m['g5_count'],
                    $m['mtp_count'],
                    $m['twins_count'],
                    $m['other_count'],
                    $m['lscs_count'],
                    $m['normal_count'],
                    $m['sterilisation_count'],
                    $m['babies_count'],
                    $m['male_babies'],
                    $m['female_babies'],
                ]));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * CSV Exporter for Delivery Report (Primi, G2, G3, G4, G5, MTP & Twins).
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function exportDeliveryCsv(array $rows): StreamedResponse
    {
        $filename = 'delivery_report_primi_g2_g5_mtp_twins_' . date('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, CsvSanitizer::row([
                'S.No',
                'Category (Primi/G2-G5/MTP)',
                'Gravida Group',
                'Is MTP',
                'Is Twins',
                'Delivery Mode',
                'Sterilisation',
                'Mother Name',
                'Age',
                'UHID',
                'IP No',
                'MRD No',
                'Admission Date',
                'Delivery / Procedure Date',
                'Discharge Date',
                'Diagnosis',
                'ICD Code',
                'Procedure Done',
                'Obstetrician / Surgeon',
                'Pediatrician',
                'Total Babies',
                'Male / Female Babies',
                'Status',
            ]));

            foreach ($rows as $idx => $row) {
                fputcsv($handle, CsvSanitizer::row([
                    $idx + 1,
                    $row['category_label'],
                    $row['gravida_label'] ?? '',
                    !empty($row['is_mtp']) ? 'Yes' : 'No',
                    !empty($row['is_twins']) ? 'Yes' : 'No',
                    $row['delivery_mode_label'],
                    !empty($row['has_sterilisation']) ? 'Yes' : 'No',
                    $row['patient_name'],
                    $row['age'] ?? '',
                    $row['uhid'],
                    $row['ip_no'],
                    $row['mrd_no'],
                    $row['admission_date_display'],
                    $row['delivery_date_display'],
                    $row['discharge_date_display'],
                    $row['diagnosis'],
                    $row['icd_code'],
                    $row['procedure_done'],
                    $row['surgeon'],
                    $row['pediatrician_name'],
                    $row['babies_count'],
                    "{$row['male_babies']} M / {$row['female_babies']} F",
                    strtoupper(str_replace('_', ' ', (string) $row['status'])),
                ]));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * 2. Surgery Report
     */
    public function surgery(Request $request)
    {
        $query = Admission::query()
            ->where(function ($q) {
                $q->whereIn('surgery_type', [Admission::WORKFLOW_SURGICAL, Admission::WORKFLOW_UROLOGY, Admission::WORKFLOW_DELIVERY])
                    ->orWhereNotNull('procedure_done')
                    ->orWhereNotNull('procedure_name');
            })
            ->latest('procedure_at')
            ->latest('admission_at');

        // Date range (defaults to current calendar month unless all_dates or explicit dates passed)
        $dateRange = $this->resolveDateRangeFilter($request);
        $dateFrom = $dateRange['date_from'];
        $dateTo = $dateRange['date_to'];
        $allDates = $dateRange['all_dates'];
        $this->applyDateBounds($query, 'admission_at', $dateFrom, $dateTo);

        // Search
        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('patient_name', 'like', "%{$search}%")
                    ->orWhere('uhid', 'like', "%{$search}%")
                    ->orWhere('ip_no', 'like', "%{$search}%")
                    ->orWhere('procedure_name', 'like', "%{$search}%")
                    ->orWhere('procedure_done', 'like', "%{$search}%")
                    ->orWhere('surgeon', 'like', "%{$search}%");
            });
        }

        // Surgeon
        if ($surgeon = $request->input('surgeon')) {
            $query->where(function ($q) use ($surgeon) {
                $q->where('surgeon', 'like', "%{$surgeon}%")
                    ->orWhere('assisted_surgeon', 'like', "%{$surgeon}%");
            });
        }

        // Anaesthetist
        if ($anaesthetist = $request->input('anaesthetist')) {
            $query->where(function ($q) use ($anaesthetist) {
                $q->where('anaesthetist', 'like', "%{$anaesthetist}%")
                    ->orWhere('assisted_anaesthetist', 'like', "%{$anaesthetist}%");
            });
        }

        // Anesthesia Type
        if ($anaesthesiaType = $request->input('anaesthesia_type')) {
            $query->where('anaesthesia_type', 'like', "%{$anaesthesiaType}%");
        }

        // Format
        if ($format = $request->input('format')) {
            $query->where('format', $format);
        }

        // Handle CSV Export
        if ($request->input('export') === 'csv') {
            return $this->exportSurgeryCsv($query->get());
        }

        // Summary metrics
        $metricsQuery = clone $query;
        $allSurgeries = $metricsQuery->get();
        $totalSurgeries = $allSurgeries->count();

        $avgBloodLoss = $totalSurgeries > 0
            ? round($allSurgeries->whereNotNull('blood_loss_ml')->avg('blood_loss_ml'), 1)
            : 0;

        $stentPlacedCount = $allSurgeries->whereNotNull('stent_removal_date')->count();

        $topSurgeons = $allSurgeries->whereNotNull('surgeon')
            ->flatMap(fn($s) => array_filter(array_map('trim', preg_split('/[;\r\n|]+/', (string) $s->surgeon) ?: [])))
            ->countBy()
            ->sortDesc()
            ->take(5)
            ->toArray();

        $anesthesiaBreakdown = $allSurgeries->whereNotNull('anaesthesia_type')
            ->flatMap(fn($s) => array_filter(array_map('trim', preg_split('/[;\r\n|]+/', (string) $s->anaesthesia_type) ?: [])))
            ->countBy()
            ->sortDesc()
            ->take(5)
            ->toArray();

        $metrics = [
            'total_surgeries' => $totalSurgeries,
            'avg_blood_loss_ml' => $avgBloodLoss,
            'stent_placed_count' => $stentPlacedCount,
            'top_surgeons' => $topSurgeons,
            'anesthesia_breakdown' => $anesthesiaBreakdown,
        ];

        $perPage = (int) $request->input('per_page', 25);
        if ($perPage < 5 || $perPage > 200)
            $perPage = 25;

        $surgeries = $query->paginate($perPage)->withQueryString();
        $filters = $request->only(['search', 'surgeon', 'anaesthetist', 'anaesthesia_type', 'format', 'per_page']);
        $filters['date_from'] = $dateFrom ?? '';
        $filters['date_to'] = $dateTo ?? '';
        $filters['all_dates'] = $allDates;
        $filters['per_page'] = $perPage;

        $clinicalStaff = ClinicalStaff::cachedActive();
        $anesthesiaTypes = AnesthesiaType::cachedActive();

        return Inertia::render('Reports/SurgeryReport', compact('surgeries', 'metrics', 'filters', 'clinicalStaff', 'anesthesiaTypes'));
    }

    /**
     * 3. Medical Case Report
     */
    public function medical(Request $request)
    {
        $query = Admission::query()
            ->where('surgery_type', 'medical')
            ->latest('admission_at');

        // Date range (defaults to current calendar month unless all_dates or explicit dates passed)
        $dateRange = $this->resolveDateRangeFilter($request);
        $dateFrom = $dateRange['date_from'];
        $dateTo = $dateRange['date_to'];
        $allDates = $dateRange['all_dates'];
        $this->applyDateBounds($query, 'admission_at', $dateFrom, $dateTo);

        // Search
        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('patient_name', 'like', "%{$search}%")
                    ->orWhere('uhid', 'like', "%{$search}%")
                    ->orWhere('ip_no', 'like', "%{$search}%")
                    ->orWhere('diagnosis', 'like', "%{$search}%")
                    ->orWhere('consultant', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%");
            });
        }

        // Department
        if ($dept = $request->input('department')) {
            $query->where('department', $dept);
        }

        // Consultant
        if ($consultant = $request->input('consultant')) {
            $query->where('consultant', $consultant);
        }

        // Status
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        // Payment / Insurance Mode
        if ($paymentMode = $request->input('payment_mode')) {
            $query->where('payment_mode', $paymentMode);
        }

        // Handle CSV Export
        if ($request->input('export') === 'csv') {
            return $this->exportMedicalCsv($query->get());
        }

        // Summary metrics
        $metricsQuery = clone $query;
        $allMedical = $metricsQuery->get();
        $totalCases = $allMedical->count();

        $activeInpatients = $allMedical->filter(fn($a) => empty($a->discharge_at))->count();
        $dischargedCases = $allMedical->filter(fn($a) => !empty($a->discharge_at))->count();

        // Calculate Average Length of Stay in Days
        $stays = $allMedical->filter(fn($a) => !empty($a->admission_at) && !empty($a->discharge_at))
            ->map(function ($a) {
                return Carbon::parse($a->admission_at)->diffInDays(Carbon::parse($a->discharge_at)) ?: 1;
            });
        $avgStayDays = $stays->count() > 0 ? round($stays->avg(), 1) : 0;

        $topDepartments = $allMedical->whereNotNull('department')
            ->groupBy('department')
            ->map->count()
            ->sortDesc()
            ->take(5)
            ->toArray();

        $metrics = [
            'total_medical_cases' => $totalCases,
            'active_inpatient_count' => $activeInpatients,
            'discharged_count' => $dischargedCases,
            'avg_stay_days' => $avgStayDays,
            'top_departments' => $topDepartments,
        ];

        $perPage = (int) $request->input('per_page', 25);
        if ($perPage < 5 || $perPage > 200)
            $perPage = 25;

        $medicalCases = $query->paginate($perPage)->withQueryString();
        $filters = $request->only(['search', 'department', 'consultant', 'status', 'payment_mode', 'per_page']);
        $filters['date_from'] = $dateFrom ?? '';
        $filters['date_to'] = $dateTo ?? '';
        $filters['all_dates'] = $allDates;
        $filters['per_page'] = $perPage;

        $clinicalStaff = ClinicalStaff::cachedActive();

        return Inertia::render('Reports/MedicalReport', compact('medicalCases', 'metrics', 'filters', 'clinicalStaff'));
    }

    /**
     * 4. Month Wise Report
     */
    public function monthWise(Request $request)
    {
        [, , $now] = $this->currentMonthWindow();
        $defaultYear = (int) $now->format('Y');

        $year = (int) $request->input('year', $defaultYear);
        if ($year < 2020 || $year > 2040) {
            $year = $defaultYear;
        }

        $rawMonth = trim((string) $request->input('month', ''));
        if (strtolower($rawMonth) === 'all') {
            $month = 'all';
        } elseif ($rawMonth === '') {
            $month = (string) $now->month;
        } elseif (preg_match('/^\d{4}-(\d{1,2})$/', $rawMonth, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            $month = (string) ((int) $m[1]);
        } elseif (is_numeric($rawMonth) && (int) $rawMonth >= 1 && (int) $rawMonth <= 12) {
            $month = (string) ((int) $rawMonth);
        } else {
            $month = (string) $now->month;
        }

        // Available years for dropdown
        $minYear = Admission::min('admission_at') ? Carbon::parse(Admission::min('admission_at'))->year : $year;
        $availableYears = range(max($minYear, 2024), max($year, (int) date('Y') + 1));

        // Month-by-month stats
        $yearAdmissions = Admission::query()
            ->whereYear('admission_at', $year)
            ->get();

        $monthNames = [
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
        ];

        $monthlyStats = [];
        for ($m = 1; $m <= 12; $m++) {
            $subset = $yearAdmissions->filter(function ($a) use ($m) {
                return $a->admission_at && Carbon::parse($a->admission_at)->month === $m;
            });

            $deliveries = $subset->where('surgery_type', Admission::WORKFLOW_DELIVERY)->count();
            $surgeries = $subset->whereIn('surgery_type', Admission::SURGICAL_WORKFLOWS)->count();
            $medical = $subset->where('surgery_type', Admission::WORKFLOW_MEDICAL)->count();
            $observation = $subset->where('surgery_type', Admission::WORKFLOW_OBSERVATION)->count();
            $discharged = $subset->filter(fn($a) => !empty($a->discharge_at))->count();
            $insurance = $subset->filter(fn($a) => !empty($a->payment_mode) && $a->payment_mode !== 'cash' && $a->payment_mode !== 'self')->count();
            $cash = $subset->filter(fn($a) => empty($a->payment_mode) || $a->payment_mode === 'cash' || $a->payment_mode === 'self')->count();

            $monthlyStats[] = [
                'month_num' => $m,
                'month_name' => $monthNames[$m],
                'total_admissions' => $subset->count(),
                'deliveries_count' => $deliveries,
                'surgeries_count' => $surgeries,
                'medical_count' => $medical,
                'observation_count' => $observation,
                'discharged_count' => $discharged,
                'insurance_count' => $insurance,
                'cash_count' => $cash,
            ];
        }

        // Summary totals for selected year
        $yearSummary = [
            'year' => $year,
            'total_admissions' => $yearAdmissions->count(),
            'total_deliveries' => $yearAdmissions->where('surgery_type', Admission::WORKFLOW_DELIVERY)->count(),
            'total_surgeries' => $yearAdmissions->whereIn('surgery_type', Admission::SURGICAL_WORKFLOWS)->count(),
            'total_medical' => $yearAdmissions->where('surgery_type', Admission::WORKFLOW_MEDICAL)->count(),
            'total_observation' => $yearAdmissions->where('surgery_type', Admission::WORKFLOW_OBSERVATION)->count(),
            'total_discharged' => $yearAdmissions->filter(fn($a) => !empty($a->discharge_at))->count(),
        ];

        // Specific month query or all
        $listQuery = Admission::query()
            ->summaryColumns()
            ->whereYear('admission_at', $year)
            ->latest('admission_at');

        if ($month !== 'all' && is_numeric($month)) {
            $listQuery->whereMonth('admission_at', (int) $month);
        }

        if ($search = trim((string) $request->input('search'))) {
            $listQuery->filterSearch($search, true);
        }

        if ($workflow = $request->input('surgery_type')) {
            $listQuery->where('surgery_type', $workflow);
        }

        if ($status = $request->input('status')) {
            $listQuery->where('status', $status);
        }

        // CSV Export
        if ($request->input('export') === 'csv') {
            $periodLabel = $month !== 'all' ? ($monthNames[(int) $month] ?? 'Month') : 'All_Months';
            return $this->exportMonthWiseCsv($listQuery->get(), $year, $periodLabel);
        }

        $perPage = (int) $request->input('per_page', 25);
        if ($perPage < 5 || $perPage > 200)
            $perPage = 25;

        $admissions = $listQuery->paginate($perPage)->withQueryString();

        $filters = $request->only(['year', 'month', 'search', 'surgery_type', 'status', 'per_page']);
        $filters['year'] = $year;
        $filters['month'] = $month;
        $filters['per_page'] = $perPage;

        return Inertia::render('Reports/MonthWiseReport', compact(
            'monthlyStats',
            'yearSummary',
            'admissions',
            'filters',
            'availableYears'
        ));
    }

    /**
     * CSV Exporter for Birth Reports
     */
    protected function exportBirthCsv($admissions): StreamedResponse
    {
        $filename = 'birth_report_' . date('Y-m-d_His') . '.csv';
        return response()->streamDownload(function () use ($admissions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, CsvSanitizer::row([
                'Admission ID',
                'Mother UHID',
                'IP Number',
                'Mother Full Name',
                'Age',
                'Admission Date',
                'Delivery Date & Time',
                'Delivery Procedure',
                'Obstetrician / Surgeon',
                'Consultant Doctor',
                'Pediatrician',
                'Total Babies',
                'Baby 1 Sex',
                'Baby 1 Birth Date & Time',
                'Baby 1 Birth Weight (kg)',
                'Baby 1 APGAR 1m',
                'Baby 1 APGAR 5m',
                'Baby 1 Neonatal Care',
                'Baby 2 Sex',
                'Baby 2 Birth Date & Time',
                'Baby 2 Birth Weight (kg)',
            ]));

            foreach ($admissions as $adm) {
                $b1 = $adm->newborns->first();
                $b2 = $adm->newborns->skip(1)->first();
                $firstBirthAt = $adm->newborns->firstWhere('birth_at', '!=', null)?->birth_at;
                $effectiveDeliveryDt = $firstBirthAt ?: ($adm->procedure_at ?: null);

                fputcsv($handle, CsvSanitizer::row([
                    $adm->id,
                    $adm->uhid,
                    $adm->ip_no,
                    $adm->patient_name,
                    $adm->age,
                    $adm->admission_at ? Carbon::parse($adm->admission_at)->format('d.m.Y H:i') : '',
                    $effectiveDeliveryDt ? Carbon::parse($effectiveDeliveryDt)->format('d.m.Y H:i') : '',
                    $adm->procedure_done ?: $adm->procedure_name ?: 'Delivery',
                    $adm->surgeon,
                    $adm->consultant,
                    $adm->pediatrician_name,
                    $adm->newborns->count(),
                    $b1 ? ucfirst((string) $b1->sex) : '',
                    $b1 && $b1->birth_at ? Carbon::parse($b1->birth_at)->format('d.m.Y H:i') : '',
                    $b1 ? $b1->birth_weight_kg : '',
                    $b1 ? $b1->apgar_1_min : '',
                    $b1 ? $b1->apgar_5_min : '',
                    $b1 ? $b1->neonatal_care : '',
                    $b2 ? ucfirst((string) $b2->sex) : '',
                    $b2 && $b2->birth_at ? Carbon::parse($b2->birth_at)->format('d.m.Y H:i') : '',
                    $b2 ? $b2->birth_weight_kg : '',
                ]));
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * CSV Exporter for Surgery Reports
     */
    protected function exportSurgeryCsv($surgeries): StreamedResponse
    {
        $filename = 'surgery_report_' . date('Y-m-d_His') . '.csv';
        return response()->streamDownload(function () use ($surgeries) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, CsvSanitizer::row([
                'Admission ID',
                'UHID',
                'IP Number',
                'Patient Name',
                'Age',
                'Sex',
                'Surgery Date & Time',
                'Procedure Done',
                'Incision',
                'Primary Surgeon',
                'Assistant Surgeon',
                'Anaesthetist',
                'Anesthesia Type',
                'Blood Loss (ml)',
                'Findings',
                'Specimen Sent',
                'Drain Placed',
                'Stent Removal Date',
                'Status',
            ]));

            foreach ($surgeries as $surg) {
                fputcsv($handle, CsvSanitizer::row([
                    $surg->id,
                    $surg->uhid,
                    $surg->ip_no,
                    $surg->patient_name,
                    $surg->age,
                    $surg->sex,
                    $surg->procedure_at ? Carbon::parse($surg->procedure_at)->format('d.m.Y H:i') : ($surg->admission_at ? Carbon::parse($surg->admission_at)->format('d.m.Y') : ''),
                    $surg->procedure_done ?: $surg->procedure_name ?: 'Surgical Procedure',
                    $surg->incision,
                    $surg->surgeon,
                    $surg->assisted_surgeon,
                    $surg->anaesthetist,
                    $surg->anaesthesia_type,
                    $surg->blood_loss_ml,
                    $surg->findings,
                    $surg->specimen,
                    $surg->drain,
                    $surg->stent_removal_date ? Carbon::parse($surg->stent_removal_date)->format('d.m.Y') : '',
                    $surg->status,
                ]));
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * CSV Exporter for Medical Case Reports
     */
    protected function exportMedicalCsv($cases): StreamedResponse
    {
        $filename = 'medical_case_report_' . date('Y-m-d_His') . '.csv';
        return response()->streamDownload(function () use ($cases) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, CsvSanitizer::row([
                'Admission ID',
                'UHID',
                'IP Number',
                'Patient Name',
                'Age',
                'Sex',
                'Admission Date',
                'Discharge Date',
                'Length of Stay (Days)',
                'Provisional / Final Diagnosis',
                'Consultant Doctor',
                'Department',
                'Ward / Room',
                'Condition at Discharge',
                'Discharge BP',
                'Discharge Pulse',
                'Discharge SpO2',
                'Payment Mode',
                'Status',
            ]));

            foreach ($cases as $case) {
                $los = ($case->admission_at && $case->discharge_at)
                    ? (Carbon::parse($case->admission_at)->diffInDays(Carbon::parse($case->discharge_at)) ?: 1)
                    : '';

                fputcsv($handle, CsvSanitizer::row([
                    $case->id,
                    $case->uhid,
                    $case->ip_no,
                    $case->patient_name,
                    $case->age,
                    $case->sex,
                    $case->admission_at ? Carbon::parse($case->admission_at)->format('d.m.Y') : '',
                    $case->discharge_at ? Carbon::parse($case->discharge_at)->format('d.m.Y') : '',
                    $los,
                    $case->diagnosis,
                    $case->consultant,
                    $case->department,
                    $case->ward_room_no,
                    $case->discharge_condition,
                    $case->discharge_bp,
                    $case->discharge_pulse,
                    $case->discharge_spo2,
                    $case->payment_mode,
                    $case->status,
                ]));
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * CSV Exporter for Month-Wise Reports
     */
    protected function exportMonthWiseCsv($admissions, int $year, string $period): StreamedResponse
    {
        $filename = "month_wise_report_{$year}_{$period}_" . date('Y-m-d_His') . '.csv';
        return response()->streamDownload(function () use ($admissions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, CsvSanitizer::row([
                'Admission ID',
                'UHID',
                'IP Number',
                'Patient Name',
                'Age',
                'Sex',
                'Format',
                'Clinical Workflow',
                'Admission Date',
                'Discharge Date',
                'Consultant Doctor',
                'Department',
                'Ward / Room',
                'Status',
            ]));

            foreach ($admissions as $adm) {
                fputcsv($handle, CsvSanitizer::row([
                    $adm->id,
                    $adm->uhid,
                    $adm->ip_no,
                    $adm->patient_name,
                    $adm->age,
                    $adm->sex,
                    $adm->format,
                    $adm->surgery_type,
                    $adm->admission_at ? Carbon::parse($adm->admission_at)->format('d.m.Y') : '',
                    $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('d.m.Y') : '',
                    $adm->consultant,
                    $adm->department,
                    $adm->ward_room_no,
                    $adm->status,
                ]));
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Format vital measurements concisely for reports and CSV export.
     */
    protected function formatVitalsText(?string $bp, ?string $pulse, ?string $spo2): string
    {
        return implode(' | ', array_filter([
            $bp ? "BP: {$bp}" : null,
            $pulse ? "Pulse: {$pulse}" : null,
            $spo2 ? "SpO2: {$spo2}" : null,
        ]));
    }

    /**
     * CSV Exporter for Complete Daily Report (Admissions, Discharges, and Inpatients)
     */
    protected function exportDayCsv(array $sections, string $sectionFilter, string $label): StreamedResponse
    {
        $safeLabel = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $label) ?: date('Y-m-d');
        $filename = "day_report_{$safeLabel}_" . date('Y-m-d_His') . '.csv';

        $sectionMap = [
            'admissions' => '1. Admission',
            'discharges' => '2. Discharge',
            'inpatients' => '3. Inpatient',
        ];
        $activeKeys = $sectionFilter === 'all' ? array_keys($sectionMap) : [$sectionFilter];

        return response()->streamDownload(function () use ($sections, $sectionMap, $activeKeys) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, CsvSanitizer::row([
                'S.No',
                'Name',
                'UHID',
                'IPNO',
                'DOA',
                'DOO',
                'DOD',
                'Procedure Done & Incision',
                'Surgical & Anesthesia Team',
                'Delivery Details',
                'Baby Details',
                'Day Section',
                'MRD File No',
                'Age / Sex',
                'Attender & Relation',
                'Contact',
                'Address',
                'Department / Ward',
                'Consultant',
                'Workflow',
                'Format & Payment / Insurance',
                'Diagnosis & ICD',
                'Admission Vitals',
                'Stay Days',
                'Discharge Condition & Vitals',
                'Discharge Advice / Follow-Up / Removal Dates',
                'Handover / Floor / MRD Incharge & Status',
            ]));

            $serial = 0;
            foreach ($activeKeys as $key) {
                $sectionLabel = $sectionMap[$key] ?? ucfirst($key);
                $items = $sections[$key] ?? collect();

                foreach ($items as $adm) {
                    $serial++;
                    $procParts = array_filter([
                        $adm->procedure_done ?: $adm->procedure_name,
                        $adm->incision ? 'Incision: ' . $adm->incision : null,
                    ]);
                    if (empty($procParts)) {
                        $fallbackProc = Admission::workflowFallbackProcedureLabel($adm, '');
                        if ($fallbackProc !== '') {
                            $procParts[] = $fallbackProc;
                        }
                    }

                    $isNatDel = $adm->isNaturalDelivery();
                    $teamParts = array_filter([
                        $adm->surgeon ? ($isNatDel ? 'Delivered By: ' : 'Surgeon: ') . $adm->surgeon : null,
                        $adm->assisted_surgeon ? ($isNatDel ? 'Assisted By: ' : 'Asst. Surgeon: ') . $adm->assisted_surgeon : null,
                        $adm->consultant ? 'Consultant: ' . $adm->consultant : null,
                        $adm->pediatrician_name ? 'Pediatrician: ' . $adm->pediatrician_name : null,
                        $adm->anaesthetist ? 'Anaesthetist: ' . $adm->anaesthetist : null,
                        $adm->assisted_anaesthetist ? 'Asst. Anaesthetist: ' . $adm->assisted_anaesthetist : null,
                        $adm->anaesthesia_type ? ($isNatDel ? 'Pain Relief / LA: ' : 'Anaesthesia: ') . $adm->anaesthesia_type : null,
                        $adm->staff_nurse ? 'Staff Nurse: ' . $adm->staff_nurse : null,
                        $adm->ot_technician ? ($isNatDel ? 'Labour Asst: ' : 'OT Tech: ') . $adm->ot_technician : null,
                    ]);

                    $isDelivery = $adm->surgery_type === 'delivery' || $adm->newborns->isNotEmpty();
                    $deliveryDetails = '';
                    $babyDetails = '';

                    if ($isDelivery) {
                        $deliveryDetails = implode(' | ', array_filter([
                            $adm->procedure_done ?: $adm->procedure_name ?: 'Delivery',
                            $adm->picme_no ? 'PICME/RCH: ' . $adm->picme_no : null,
                            $adm->vhn_name ? 'VHN: ' . $adm->vhn_name : null,
                            $adm->phc ? 'PHC: ' . $adm->phc : null,
                            $adm->pediatrician_name ? 'Pediatrician: ' . $adm->pediatrician_name : null,
                        ]));

                        $babyDetails = $adm->newborns->map(function ($baby, $bIdx) {
                            $formattedVax = Newborn::formatBirthVaccinesText(
                                $baby->birth_vaccines,
                                $baby->vaccine_dates,
                                $baby->vaccine_date
                            );
                            $vaxStr = $formattedVax !== '' ? 'Vaccines: ' . $formattedVax : null;

                            return 'Baby ' . ($bIdx + 1) . ': ' . implode(', ', array_filter([
                                $baby->sex ?: null,
                                $baby->birth_at ? 'Born ' . Carbon::parse($baby->birth_at)->format('d.m.Y h:i A') : null,
                                $baby->birth_weight_kg ? 'Birth Wt ' . number_format((float) $baby->birth_weight_kg, 2) . ' kg' : null,
                                $baby->discharge_weight_kg ? 'Disch Wt ' . number_format((float) $baby->discharge_weight_kg, 2) . ' kg' : null,
                                ($baby->apgar_1_min !== null || $baby->apgar_5_min !== null)
                                ? 'APGAR ' . ($baby->apgar_1_min ?? '-') . '/' . ($baby->apgar_5_min ?? '-')
                                : null,
                                $baby->neonatal_care ? 'Care: ' . $baby->neonatal_care : null,
                                $baby->notes ? 'Notes: ' . $baby->notes : null,
                                $vaxStr,
                            ]));
                        })->implode(' || ');
                    }

                    $attenderText = implode(' ', array_filter([
                        $adm->attender_name,
                        $adm->attender_relation ? '(' . $adm->attender_relation . ')' : null,
                    ]));
                    $deptWard = implode(' / ', array_filter([$adm->department, $adm->ward_room_no]));
                    $diagIcd = implode(' | ', array_filter([
                        $adm->diagnosis,
                        $adm->icd_code ? 'ICD: ' . $adm->icd_code : null,
                    ]));
                    $admitVitals = $this->formatVitalsText($adm->vital_bp, $adm->vital_pulse, $adm->vital_spo2);
                    $dischVitals = $this->formatVitalsText($adm->discharge_bp, $adm->discharge_pulse, $adm->discharge_spo2);
                    $dischConditionSummary = implode(' | ', array_filter([
                        $adm->discharge_condition,
                        $dischVitals ?: null,
                    ]));
                    $adviceFollowup = implode(' | ', array_filter([
                        $adm->discharge_advice,
                        $adm->post_surgery_diet ? 'Diet: ' . $adm->post_surgery_diet : null,
                        $adm->post_surgery_activity ? 'Activity: ' . $adm->post_surgery_activity : null,
                        $adm->follow_up ? 'Follow-up: ' . $adm->follow_up : null,
                        $adm->suture_removal_date ? 'Suture Removal: ' . Carbon::parse($adm->suture_removal_date)->format('d.m.Y') : null,
                        $adm->stent_removal_date ? 'Stent Removal: ' . Carbon::parse($adm->stent_removal_date)->format('d.m.Y') : null,
                    ]));
                    $inchargeStatus = implode(' | ', array_filter([
                        $adm->handover_name ? 'Handover: ' . $adm->handover_name : null,
                        $adm->floor_incharge_name ? 'Floor: ' . $adm->floor_incharge_name : null,
                        $adm->mrd_incharge_name ? 'MRD: ' . $adm->mrd_incharge_name : null,
                        $adm->status ? 'Status: ' . strtoupper(str_replace('_', ' ', $adm->status)) : null,
                    ]));
                    $stayDaysVal = $key === 'inpatients'
                        ? ($adm->census_stay_days ?? $adm->stay_days)
                        : $adm->stay_days;

                    fputcsv($handle, CsvSanitizer::row([
                        $serial,
                        $adm->patient_name,
                        $adm->uhid,
                        $adm->ip_no,
                        $adm->admission_at ? Carbon::parse($adm->admission_at)->format('d.m.Y h:i A') : '',
                        $adm->procedure_at ? Carbon::parse($adm->procedure_at)->format('d.m.Y h:i A') : '',
                        $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('d.m.Y h:i A') : '',
                        implode(' | ', $procParts),
                        implode(' | ', $teamParts),
                        $deliveryDetails,
                        $babyDetails,
                        $sectionLabel,
                        $adm->resolved_mrd_no,
                        implode(' / ', array_filter([$adm->age ? $adm->age . ' Yrs' : null, $adm->sex])),
                        $attenderText,
                        $adm->contact,
                        $adm->address,
                        $deptWard,
                        $adm->consultant,
                        strtoupper((string) $adm->surgery_type),
                        trim(strtoupper(Admission::formatDisplayLabel($adm->format)) . ($adm->payment_summary && $adm->payment_summary !== '—' ? ' — ' . $adm->payment_summary : '')),
                        $diagIcd,
                        $admitVitals,
                        $stayDaysVal ? $stayDaysVal . ' day(s)' : '',
                        $dischConditionSummary,
                        $adviceFollowup,
                        $inchargeStatus,
                    ]));
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Full-Page High-Resolution PNG / A4 Landscape PDF Exporter for Reports
     */
    protected function streamPlaywrightReport(
        string $view,
        array $viewData,
        string $filenamePrefix,
        string $title,
        string $formatType,
        DocumentPackPdfService $pdfService
    ): Response {
        $isPdf = $formatType === 'pdf';
        $ext = $isPdf ? 'pdf' : 'png';
        $contentType = $isPdf ? 'application/pdf' : 'image/png';
        $safePrefix = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $filenamePrefix) ?: 'report';
        $filename = "{$safePrefix}_" . date('Y-m-d_His') . ".{$ext}";

        $logoPath = public_path('images/guru-hospital-logo.png');
        $logoDataUri = is_file($logoPath)
            ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))
            : null;

        $html = view($view, array_merge($viewData, [
            'logoDataUri' => $logoDataUri,
            'isPdf' => $isPdf,
        ]))->render();

        $bytes = $isPdf
            ? $pdfService->generateReportPdfWithPlaywright($html, $title)
            : $pdfService->generateReportImageWithPlaywright($html, $title);

        return response($bytes, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Content-Length' => strlen($bytes),
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * CSV Exporter for MRD Report
     */
    protected function exportMrdCsv($admissions): StreamedResponse
    {
        $filename = 'mrd_report_' . date('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($admissions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, CsvSanitizer::row([
                'S.No',
                'MRD File No',
                'Patient Name',
                'UHID',
                'IPNO',
                'Age',
                'Sex',
                'DOA',
                'DOD',
                'LOS (Days)',
                'Diagnosis',
                'ICD Code',
                'Workflow',
                'Procedure Done',
                'Consultant',
                'Department',
                'Format',
                'Payment / Insurance',
                'Handover Name',
                'Floor Incharge',
                'MRD Incharge',
                'Status',
            ]));

            foreach ($admissions->values() as $idx => $adm) {
                $los = ($adm->admission_at && $adm->discharge_at)
                    ? max(1, Carbon::parse($adm->admission_at)->diffInDays(Carbon::parse($adm->discharge_at)))
                    : '';

                fputcsv($handle, CsvSanitizer::row([
                    $idx + 1,
                    $adm->resolved_mrd_no,
                    $adm->patient_name,
                    $adm->uhid,
                    $adm->ip_no,
                    $adm->age,
                    $adm->sex,
                    $adm->admission_at ? Carbon::parse($adm->admission_at)->format('d.m.Y') : '',
                    $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('d.m.Y') : '',
                    $los,
                    $adm->diagnosis,
                    $adm->icd_code,
                    $adm->surgery_type,
                    $adm->procedure_done ?: $adm->procedure_name,
                    $adm->consultant,
                    $adm->department,
                    $adm->format,
                    $adm->payment_summary,
                    $adm->handover_name,
                    $adm->floor_incharge_name,
                    $adm->mrd_incharge_name,
                    $adm->status,
                ]));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Inpatient Report (Ward Admissions, Stay Status & Active Census Register)
     */
    public function inpatient(Request $request, DocumentPackPdfService $pdfService)
    {
        $dateRange = $this->resolveDateRangeFilter($request);
        $dateFrom = $dateRange['date_from'];
        $dateTo = $dateRange['date_to'];
        $allDates = $dateRange['all_dates'];

        $stayStatus = trim((string) $request->input('stay_status', 'all'));
        if (!in_array($stayStatus, ['all', 'in_admission', 'discharged'], true)) {
            $stayStatus = 'all';
        }

        $query = Admission::query()
            ->latest('admission_at')
            ->latest('id');

        $this->applyDateBounds($query, 'admission_at', $dateFrom, $dateTo);
        $this->applyCommonRegisterFilters($query, $request);

        if ($stayStatus === 'in_admission') {
            $query->whereNull('discharge_at')
                ->where(function ($q) {
                    $q->whereNull('format')
                        ->orWhere('format', '!=', Admission::FORMAT_CANCELLED);
                });
        } elseif ($stayStatus === 'discharged') {
            $query->whereNotNull('discharge_at');
        }

        [, , $now] = $this->currentMonthWindow();
        $todayIso = $now->toDateString();
        $censusDate = (!$allDates && $dateTo && $dateTo < $todayIso) ? $dateTo : $todayIso;

        $allMatches = $this->enrichDayAdmissions((clone $query)->get(), $censusDate);

        if ($request->input('export') === 'csv') {
            return $this->exportInpatientCsv($allMatches);
        }

        $insuranceCount = $allMatches->filter(fn ($a) => $a->isInsurance() || in_array($a->format, ['cmchistn', 'private'], true))->count();
        $stayAvg = $allMatches->whereNotNull('stay_days')->avg('stay_days');

        $metrics = [
            'total_inpatients' => $allMatches->count(),
            'active_in_ward' => $allMatches->filter(fn ($a) => empty($a->discharge_at) && !$a->isCancelled())->count(),
            'discharged_count' => $allMatches->filter(fn ($a) => !empty($a->discharge_at))->count(),
            'avg_stay_days' => $stayAvg !== null ? round((float) $stayAvg, 1) : 0,
            'insurance_count' => $insuranceCount,
            'cash_count' => $allMatches->count() - $insuranceCount,
            'delivery_count' => $allMatches->where('surgery_type', Admission::WORKFLOW_DELIVERY)->count(),
            'surgical_count' => $allMatches->whereIn('surgery_type', Admission::SURGICAL_WORKFLOWS)->count(),
            'medical_count' => $allMatches->where('surgery_type', Admission::WORKFLOW_MEDICAL)->count(),
            'observation_count' => $allMatches->where('surgery_type', Admission::WORKFLOW_OBSERVATION)->count(),
        ];

        $exportFormat = strtolower(trim((string) $request->input('export', '')));
        if (in_array($exportFormat, ['pdf', 'image'], true)) {
            $periodLabel = ($dateFrom || $dateTo)
                ? trim(($dateFrom ? Carbon::parse($dateFrom)->format('d.m.Y') : 'Start') . ' to ' . ($dateTo ? Carbon::parse($dateTo)->format('d.m.Y') : 'End'))
                : 'All Historical Dates';
            $rangeSlug = ($dateFrom || $dateTo) ? trim(($dateFrom ?: 'start') . '_to_' . ($dateTo ?: 'end')) : 'all';

            return $this->streamPlaywrightReport(
                'pdf.inpatient-report-image',
                [
                    'records' => $allMatches,
                    'metrics' => $metrics,
                    'filters' => [
                        'search' => trim((string) $request->input('search', '')),
                        'stay_status' => $stayStatus,
                        'surgery_type' => trim((string) $request->input('surgery_type', '')),
                        'format' => trim((string) $request->input('format', '')),
                        'consultant' => trim((string) $request->input('consultant', '')),
                        'payment_mode' => trim((string) $request->input('payment_mode', '')),
                        'date_from' => $dateFrom ?? '',
                        'date_to' => $dateTo ?? '',
                        'all_dates' => $allDates,
                    ],
                    'periodLabel' => $periodLabel,
                ],
                "inpatient_report_{$rangeSlug}",
                "GURU HOSPITAL — Inpatient Report ({$periodLabel})",
                $exportFormat,
                $pdfService
            );
        }

        $perPage = (int) $request->input('per_page', 25);
        if ($perPage < 5 || $perPage > 200) {
            $perPage = 25;
        }

        $records = $query->paginate($perPage)->withQueryString();
        $this->enrichDayAdmissions($records->getCollection(), $censusDate);

        $filters = $request->only(['search', 'surgery_type', 'format', 'consultant', 'payment_mode', 'per_page']);
        $filters['stay_status'] = $stayStatus;
        $filters['date_from'] = $dateFrom ?? '';
        $filters['date_to'] = $dateTo ?? '';
        $filters['all_dates'] = $allDates;
        $filters['per_page'] = $perPage;

        $clinicalStaff = ClinicalStaff::cachedActive();

        return Inertia::render('Reports/InpatientReport', compact('records', 'metrics', 'filters', 'clinicalStaff'));
    }

    /**
     * Discharge Report (Discharged Patients Register, LOS, Discharge Condition & Follow-up)
     */
    public function discharge(Request $request, DocumentPackPdfService $pdfService)
    {
        $dateRange = $this->resolveDateRangeFilter($request);
        $dateFrom = $dateRange['date_from'];
        $dateTo = $dateRange['date_to'];
        $allDates = $dateRange['all_dates'];

        $query = Admission::query()
            ->whereNotNull('discharge_at')
            ->latest('discharge_at')
            ->latest('id');

        $this->applyDateBounds($query, 'discharge_at', $dateFrom, $dateTo);
        $this->applyCommonRegisterFilters($query, $request);

        if ($status = $request->input('status')) {
            $normalizedStatus = $status === 'returned' ? 'returned_for_correction' : (string) $status;
            $query->where('status', $normalizedStatus);
        }

        [, , $now] = $this->currentMonthWindow();
        $todayIso = $now->toDateString();
        $censusDate = (!$allDates && $dateTo && $dateTo < $todayIso) ? $dateTo : $todayIso;

        $allMatches = $this->enrichDayAdmissions((clone $query)->get(), $censusDate);

        if ($request->input('export') === 'csv') {
            return $this->exportDischargeCsv($allMatches);
        }

        $insuranceCount = $allMatches->filter(fn ($a) => $a->isInsurance() || in_array($a->format, ['cmchistn', 'private'], true))->count();
        $stayAvg = $allMatches->whereNotNull('stay_days')->avg('stay_days');

        $metrics = [
            'total_discharges' => $allMatches->count(),
            'avg_stay_days' => $stayAvg !== null ? round((float) $stayAvg, 1) : 0,
            'approved_generated_count' => $allMatches->whereIn('status', ['approved', 'generated'])->count(),
            'at_request_count' => $allMatches->where('format', Admission::FORMAT_AT_REQUEST)->count(),
            'insurance_count' => $insuranceCount,
            'cash_count' => $allMatches->count() - $insuranceCount,
            'delivery_count' => $allMatches->where('surgery_type', Admission::WORKFLOW_DELIVERY)->count(),
            'surgical_count' => $allMatches->whereIn('surgery_type', Admission::SURGICAL_WORKFLOWS)->count(),
            'medical_count' => $allMatches->where('surgery_type', Admission::WORKFLOW_MEDICAL)->count(),
            'observation_count' => $allMatches->where('surgery_type', Admission::WORKFLOW_OBSERVATION)->count(),
        ];

        $exportFormat = strtolower(trim((string) $request->input('export', '')));
        if (in_array($exportFormat, ['pdf', 'image'], true)) {
            $periodLabel = ($dateFrom || $dateTo)
                ? trim(($dateFrom ? Carbon::parse($dateFrom)->format('d.m.Y') : 'Start') . ' to ' . ($dateTo ? Carbon::parse($dateTo)->format('d.m.Y') : 'End'))
                : 'All Historical Dates';
            $rangeSlug = ($dateFrom || $dateTo) ? trim(($dateFrom ?: 'start') . '_to_' . ($dateTo ?: 'end')) : 'all';

            return $this->streamPlaywrightReport(
                'pdf.discharge-report-image',
                [
                    'records' => $allMatches,
                    'metrics' => $metrics,
                    'filters' => [
                        'search' => trim((string) $request->input('search', '')),
                        'surgery_type' => trim((string) $request->input('surgery_type', '')),
                        'format' => trim((string) $request->input('format', '')),
                        'consultant' => trim((string) $request->input('consultant', '')),
                        'payment_mode' => trim((string) $request->input('payment_mode', '')),
                        'status' => trim((string) $request->input('status', '')),
                        'date_from' => $dateFrom ?? '',
                        'date_to' => $dateTo ?? '',
                        'all_dates' => $allDates,
                    ],
                    'periodLabel' => $periodLabel,
                ],
                "discharge_report_{$rangeSlug}",
                "GURU HOSPITAL — Discharge Report ({$periodLabel})",
                $exportFormat,
                $pdfService
            );
        }

        $perPage = (int) $request->input('per_page', 25);
        if ($perPage < 5 || $perPage > 200) {
            $perPage = 25;
        }

        $records = $query->paginate($perPage)->withQueryString();
        $this->enrichDayAdmissions($records->getCollection(), $censusDate);

        $filters = $request->only(['search', 'surgery_type', 'format', 'consultant', 'payment_mode', 'status', 'per_page']);
        $filters['date_from'] = $dateFrom ?? '';
        $filters['date_to'] = $dateTo ?? '';
        $filters['all_dates'] = $allDates;
        $filters['per_page'] = $perPage;

        $clinicalStaff = ClinicalStaff::cachedActive();

        return Inertia::render('Reports/DischargeReport', compact('records', 'metrics', 'filters', 'clinicalStaff'));
    }

    /**
     * Apply shared search, workflow, format, consultant, and payment filters for inpatient and discharge reports.
     */
    protected function applyCommonRegisterFilters(Builder $query, Request $request): void
    {
        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('patient_name', 'like', "%{$search}%")
                    ->orWhere('uhid', 'like', "%{$search}%")
                    ->orWhere('ip_no', 'like', "%{$search}%")
                    ->orWhere('mrd_no', 'like', "%{$search}%")
                    ->orWhere('diagnosis', 'like', "%{$search}%")
                    ->orWhere('icd_code', 'like', "%{$search}%")
                    ->orWhere('consultant', 'like', "%{$search}%")
                    ->orWhere('surgeon', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhere('procedure_done', 'like', "%{$search}%")
                    ->orWhere('procedure_name', 'like', "%{$search}%");
            });
        }

        if ($workflow = $request->input('surgery_type')) {
            $query->where('surgery_type', $workflow);
        }

        if ($format = $request->input('format')) {
            $query->where('format', $format);
        }

        if ($consultant = trim((string) $request->input('consultant'))) {
            $query->where(function ($q) use ($consultant) {
                $q->where('consultant', 'like', "%{$consultant}%")
                    ->orWhere('surgeon', 'like', "%{$consultant}%");
            });
        }

        if ($paymentMode = $request->input('payment_mode')) {
            $normalized = strtolower((string) $paymentMode);
            if ($normalized === 'insurance') {
                $query->where(function ($q) {
                    $q->where('payment_mode', 'insurance')
                        ->orWhereIn('format', ['cmchistn', 'private']);
                });
            } elseif ($normalized === 'cash') {
                $query->where(function ($q) {
                    $q->whereNull('payment_mode')
                        ->orWhereIn('payment_mode', ['cash', 'self', 'Cash', 'Self']);
                })->where(function ($q) {
                    $q->whereNull('format')
                        ->orWhereNotIn('format', ['cmchistn', 'private']);
                });
            }
        }
    }

    /**
     * CSV Exporter for Inpatient Report
     */
    protected function exportInpatientCsv($admissions): StreamedResponse
    {
        $filename = 'inpatient_report_' . date('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($admissions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, CsvSanitizer::row([
                'S.No',
                'Patient Name',
                'UHID',
                'IP No',
                'MRD File No',
                'Age',
                'Sex',
                'Contact',
                'Department',
                'Consultant / Treating Doctor',
                'Workflow',
                'Format / Payment',
                'Admission Date & Time',
                'Discharge Date & Time',
                'Stay Status',
                'Stay Days',
                'Diagnosis / ICD',
                'Admitting Vitals',
                'Workflow Status',
            ]));

            foreach ($admissions->values() as $idx => $adm) {
                $stayStatus = $adm->isCancelled()
                    ? 'Cancelled'
                    : (empty($adm->discharge_at) ? 'In Admission (Active)' : 'Discharged');
                $diag = implode(' | ', array_filter([
                    $adm->diagnosis,
                    $adm->icd_code ? 'ICD: ' . $adm->icd_code : null,
                ]));
                $vitals = $this->formatVitalsText($adm->vital_bp, $adm->vital_pulse, $adm->vital_spo2);

                fputcsv($handle, CsvSanitizer::row([
                    $idx + 1,
                    $adm->patient_name,
                    $adm->uhid,
                    $adm->ip_no,
                    $adm->resolved_mrd_no,
                    $adm->age,
                    $adm->sex,
                    $adm->contact,
                    $adm->department,
                    $adm->consultant ?: $adm->surgeon,
                    strtoupper((string) $adm->surgery_type),
                    trim(strtoupper(Admission::formatDisplayLabel($adm->format)) . ($adm->payment_summary && $adm->payment_summary !== '—' ? ' — ' . $adm->payment_summary : '')),
                    $adm->admission_at ? Carbon::parse($adm->admission_at)->format('d.m.Y h:i A') : '',
                    $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('d.m.Y h:i A') : '',
                    $stayStatus,
                    $adm->stay_days ?? '',
                    $diag,
                    $vitals,
                    strtoupper(str_replace('_', ' ', (string) $adm->status)),
                ]));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * CSV Exporter for Discharge Report
     */
    protected function exportDischargeCsv($admissions): StreamedResponse
    {
        $filename = 'discharge_report_' . date('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($admissions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, CsvSanitizer::row([
                'S.No',
                'Patient Name',
                'UHID',
                'IP No',
                'MRD File No',
                'Age',
                'Sex',
                'Contact',
                'Department',
                'Consultant / Surgeon',
                'Workflow',
                'Format / Payment',
                'Admission Date & Time',
                'Discharge Date & Time',
                'Stay Days',
                'Diagnosis / ICD',
                'Procedure Done',
                'Discharge Condition & Vitals',
                'Advice & Follow-Up',
                'MRD / Handover',
                'Status',
            ]));

            foreach ($admissions->values() as $idx => $adm) {
                $diag = implode(' | ', array_filter([
                    $adm->diagnosis,
                    $adm->icd_code ? 'ICD: ' . $adm->icd_code : null,
                ]));
                $dischVitals = $this->formatVitalsText($adm->discharge_bp, $adm->discharge_pulse, $adm->discharge_spo2);
                $conditionSummary = implode(' | ', array_filter([
                    $adm->discharge_condition,
                    $dischVitals ?: null,
                ]));
                $adviceFollowup = implode(' | ', array_filter([
                    $adm->discharge_advice,
                    $adm->follow_up ? 'Follow-up: ' . $adm->follow_up : null,
                    $adm->suture_removal_date ? 'Suture Removal: ' . Carbon::parse($adm->suture_removal_date)->format('d.m.Y') : null,
                    $adm->stent_removal_date ? 'Stent Removal: ' . Carbon::parse($adm->stent_removal_date)->format('d.m.Y') : null,
                ]));
                $handover = implode(' | ', array_filter([
                    $adm->handover_name ? 'Handover: ' . $adm->handover_name : null,
                    $adm->floor_incharge_name ? 'Floor: ' . $adm->floor_incharge_name : null,
                    $adm->mrd_incharge_name ? 'MRD: ' . $adm->mrd_incharge_name : null,
                ]));

                fputcsv($handle, CsvSanitizer::row([
                    $idx + 1,
                    $adm->patient_name,
                    $adm->uhid,
                    $adm->ip_no,
                    $adm->resolved_mrd_no,
                    $adm->age,
                    $adm->sex,
                    $adm->contact,
                    $adm->department,
                    $adm->consultant ?: $adm->surgeon,
                    strtoupper((string) $adm->surgery_type),
                    trim(strtoupper(Admission::formatDisplayLabel($adm->format)) . ($adm->payment_summary && $adm->payment_summary !== '—' ? ' — ' . $adm->payment_summary : '')),
                    $adm->admission_at ? Carbon::parse($adm->admission_at)->format('d.m.Y h:i A') : '',
                    $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('d.m.Y h:i A') : '',
                    $adm->stay_days ?? '',
                    $diag,
                    $adm->procedure_done ?: $adm->procedure_name,
                    $conditionSummary,
                    $adviceFollowup,
                    $handover,
                    strtoupper(str_replace('_', ' ', (string) $adm->status)),
                ]));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Institutional Monthly Progress Report on Family Welfare Programme (Private Facilities)
     * — Strictly "During the Month" driven by Select Month (YYYY-MM).
     */
    public function familyWelfare(
        Request $request,
        FamilyWelfareMonthlyReportService $fwService,
        DocumentPackPdfService $pdfService
    ) {
        $month = $fwService->resolveMonth((string) $request->input('month', ''));
        $report = $fwService->build($month);

        $exportFormat = strtolower(trim((string) $request->input('export', '')));
        if ($exportFormat === 'csv') {
            return $this->exportFamilyWelfareCsv($report, $fwService);
        }

        if (in_array($exportFormat, ['pdf', 'image'], true)) {
            $isPdf = $exportFormat === 'pdf';
            $ext = $isPdf ? 'pdf' : 'png';
            $contentType = $isPdf ? 'application/pdf' : 'image/png';
            $filename = "family_welfare_monthly_report_{$month}_" . date('Ymd_His') . ".{$ext}";
            $title = "FAMILY WELFARE MONTHLY PROGRESS REPORT — {$report['month_label']} ({$report['institution_name']})";

            $logoPath = public_path('images/guru-hospital-logo.png');
            $logoDataUri = is_file($logoPath)
                ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))
                : null;

            $html = view('pdf.family-welfare-report', [
                'report' => $report,
                'logoDataUri' => $logoDataUri,
                'isPdf' => $isPdf,
            ])->render();

            $bytes = $isPdf
                ? $pdfService->generatePortraitPdfWithPlaywright($html, $title)
                : $pdfService->generateReportImageWithPlaywright($html, $title);

            return response($bytes, 200, [
                'Content-Type' => $contentType,
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Content-Length' => strlen($bytes),
                'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
        }

        return Inertia::render('Reports/FamilyWelfareReport', [
            'report' => $report,
        ]);
    }

    /**
     * Save manual monthly overrides (e.g., Rural/Urban adjustments, Nirodh, Antara, Chhaya, Religion, SC/ST)
     * for the selected month without altering underlying admission/newborn records.
     */
    public function saveFamilyWelfare(
        Request $request,
        FamilyWelfareMonthlyReportService $fwService
    ) {
        $validated = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'institution_name' => ['nullable', 'string', 'max:180'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'overrides' => ['nullable', 'array'],
            'reset_to_auto' => ['nullable', 'boolean'],
        ]);

        $month = $validated['month'];
        $allowedKeys = array_flip(FamilyWelfareMonthlyReportService::allowedCellKeys());

        $cleanOverrides = [];
        if (empty($validated['reset_to_auto'])) {
            foreach ((array) ($validated['overrides'] ?? []) as $key => $val) {
                if (!isset($allowedKeys[$key]) || $val === null || $val === '') {
                    continue;
                }
                if (is_numeric($val)) {
                    $intVal = max(0, min(999999, (int) $val));
                    $cleanOverrides[$key] = $intVal;
                }
            }
        }

        $institutionName = trim((string) ($validated['institution_name'] ?? ''));

        FamilyWelfareMonthlyReport::updateOrCreate(
            ['report_month' => $month],
            [
                'institution_name' => $institutionName !== '' ? $institutionName : FamilyWelfareMonthlyReportService::DEFAULT_INSTITUTION,
                'overrides' => empty($cleanOverrides) ? null : $cleanOverrides,
                'remarks' => isset($validated['remarks']) ? trim((string) $validated['remarks']) : null,
                'updated_by' => $request->user()?->id,
            ]
        );

        $message = !empty($validated['reset_to_auto'])
            ? "Reset all Family Welfare counts for {$month} back to live auto-detected hospital data."
            : "Saved Family Welfare monthly report adjustments for {$month}.";

        return redirect()
            ->route('reports.family-welfare', ['month' => $month])
            ->with('success', $message);
    }

    /**
     * CSV Exporter for Institutional Monthly Progress Report on Family Welfare Programme (During the Month).
     */
    protected function exportFamilyWelfareCsv(
        array $report,
        FamilyWelfareMonthlyReportService $fwService
    ): StreamedResponse {
        $filename = "family_welfare_monthly_report_{$report['month']}_" . date('Ymd_His') . '.csv';
        $rows = $fwService->buildCsvRows($report);

        return response()->streamDownload(function () use ($rows) {
            echo "\xEF\xBB\xBF";
            $handle = fopen('php://output', 'w');
            foreach ($rows as $line) {
                fputcsv($handle, CsvSanitizer::row($line));
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
