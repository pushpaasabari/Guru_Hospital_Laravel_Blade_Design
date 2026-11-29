<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAdmissionRequest;
use App\Http\Requests\UpdateAdmissionRequest;
use App\Http\Requests\UpdateSurgeryRequest;
use App\Http\Requests\UpdateTestReportsRequest;
use App\Http\Requests\UpdateDischargeRequest;
use App\Models\Admission;
use App\Models\AnesthesiaType;
use App\Models\ClinicalDropdownOption;
use App\Models\ClinicalStaff;
use App\Models\DocumentRevision;
use App\Models\Newborn;
use App\Services\AuditService;
use App\Support\AdmissionInputNormalizer;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class AdmissionController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Admission::class);

        return Inertia::render('Admissions/Index', Admission::buildDirectoryListing($request, 200));
    }

    public function create(): Response
    {
        $this->authorize('create', Admission::class);
        $clinicalStaff = ClinicalStaff::cachedActive();
        $anesthesiaTypes = AnesthesiaType::cachedActive();

        return Inertia::render('Admissions/Create', compact('clinicalStaff', 'anesthesiaTypes'));
    }

    public function store(StoreAdmissionRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $newborns = $validated['newborns'] ?? [];
        unset($validated['newborns']);

        $validated = $this->resolveAssistedBy($validated);
        $validated['created_by'] = $request->user()->id;
        $validated['status'] = 'draft';

        $admission = DB::transaction(function () use ($validated, $newborns) {
            $admission = Admission::create($validated);
            $this->syncNewborns($admission, $newborns, false);

            AuditService::log(
                'admission.created',
                'Admission',
                $admission->id,
                "New admission created for {$admission->patient_name} (UHID: {$admission->uhid}, IP: {$admission->ip_no})",
                null,
                $admission->toArray()
            );

            return $admission;
        });

        $redirectTo = $request->input('redirect_to', $request->input('next_step', 'clinical'));
        if ($redirectTo === 'preview') {
            return redirect()->route('documents.preview', $admission)
                ->with('status', 'Draft admission saved successfully.');
        }
        if ($redirectTo === 'test-reports') {
            return redirect()->route('admissions.test-reports', $admission)
                ->with('status', 'Admission details saved successfully. Proceed to Laboratory & Diagnostic Test Reports.');
        }
        if ($redirectTo === 'surgery') {
            return redirect()->route('admissions.surgery', $admission)
                ->with('status', 'Admission details saved successfully. Proceed to Labour / LSCS / Surgery.');
        }

        return redirect()->route('admissions.clinical', $admission)
            ->with('status', 'Admission details saved successfully. Proceed to Clinical Assessment.');
    }

    public function show(Request $request, Admission $admission): Response
    {
        return app(DocumentPackController::class)->preview($request, $admission);
    }

    public function edit(Admission $admission): Response
    {
        $this->authorize('update', $admission);
        $admission->load('newborns');
        $clinicalStaff = ClinicalStaff::cachedActive();
        $anesthesiaTypes = AnesthesiaType::cachedActive();

        return Inertia::render('Admissions/Edit', compact('admission', 'clinicalStaff', 'anesthesiaTypes'));
    }

    public function update(UpdateAdmissionRequest $request, Admission $admission): RedirectResponse
    {
        $validated = $request->validated();
        $newborns = $validated['newborns'] ?? [];
        unset($validated['newborns']);

        $validated = $this->resolveAssistedBy($validated);
        $oldData = $admission->toArray();

        DB::transaction(function () use ($admission, $validated, $newborns, $oldData) {
            $admission->update($validated);
            $this->syncNewborns($admission, $newborns);

            AuditService::log(
                'admission.updated',
                'Admission',
                $admission->id,
                "Admission updated for {$admission->patient_name}",
                $oldData,
                $admission->toArray()
            );
        });

        $nextStep = $request->input('next_step', 'clinical');
        if ($nextStep === 'stay') {
            return redirect()->route('admissions.edit', $admission)
                ->with('status', 'Admission details updated successfully.');
        }
        if ($nextStep === 'preview') {
            return redirect()->route('documents.preview', $admission)
                ->with('status', 'Admission details updated successfully.');
        }
        if ($nextStep === 'test-reports') {
            return redirect()->route('admissions.test-reports', $admission)
                ->with('status', 'Admission details updated. Proceed to Laboratory & Diagnostic Test Reports.');
        }
        if ($nextStep === 'surgery') {
            return redirect()->route('admissions.surgery', $admission)
                ->with('status', 'Admission details updated. Proceed to Labour / LSCS / Surgery.');
        }

        return redirect()->route('admissions.clinical', $admission)
            ->with('status', 'Admission details updated. Proceed to Clinical Assessment.');
    }

    public function editClinical(Admission $admission): Response
    {
        $this->authorize('update', $admission);
        return Inertia::render('Admissions/Clinical', compact('admission'));
    }

    public function updateClinical(Request $request, Admission $admission): RedirectResponse
    {
        $this->authorize('update', $admission);
        $validated = $request->validate([
            'clinical_history' => ['nullable', 'string', 'max:10000'],
            'examination' => ['nullable', 'string', 'max:10000'],
        ]);

        $validated['clinical_history'] = AdmissionInputNormalizer::toUpper($validated['clinical_history'] ?? null);
        $validated['examination'] = AdmissionInputNormalizer::toUpper($validated['examination'] ?? null);

        $oldData = $admission->toArray();
        $admission->update($validated);

        AuditService::log(
            'admission.clinical_updated',
            'Admission',
            $admission->id,
            "Clinical assessment updated for {$admission->patient_name}",
            $oldData,
            $admission->toArray()
        );

        $nextStep = $request->input('next_step', 'test-reports');
        if ($nextStep === 'stay') {
            return redirect()->route('admissions.clinical', $admission)
                ->with('status', 'Clinical assessment saved successfully.');
        }
        if ($nextStep === 'admission') {
            return redirect()->route('admissions.edit', $admission)
                ->with('status', 'Clinical assessment saved. Proceed to Admission Details.');
        }
        if ($nextStep === 'preview') {
            return redirect()->route('documents.preview', $admission)
                ->with('status', 'Clinical assessment saved successfully.');
        }

        return redirect()->route('admissions.test-reports', $admission)
            ->with('status', 'Clinical assessment saved. Proceed to Laboratory & Diagnostic Test Reports.');
    }

    public function editSurgery(Admission $admission): Response
    {
        $this->authorize('update', $admission);
        $admission->load('newborns');
        $clinicalStaff = ClinicalStaff::cachedActive();
        $anesthesiaTypes = AnesthesiaType::cachedActive();
        $postopOrderGroups = ClinicalDropdownOption::groupedOptionsFor(
            ClinicalDropdownOption::TYPE_POSTOP_ORDER
        );

        return Inertia::render(
            'Admissions/Surgery',
            compact('admission', 'clinicalStaff', 'anesthesiaTypes', 'postopOrderGroups')
        );
    }

    public function updateSurgery(UpdateSurgeryRequest $request, Admission $admission): RedirectResponse
    {
        $validated = $request->validated();
        $newborns = $validated['newborns'] ?? [];
        unset($validated['newborns']);

        $validated = $this->resolveAssistedBy($validated);
        $oldData = $admission->toArray();

        DB::transaction(function () use ($admission, $validated, $newborns, $oldData) {
            $admission->update($validated);
            $this->syncNewborns($admission, $newborns);

            AuditService::log(
                'admission.surgery_updated',
                'Admission',
                $admission->id,
                "Surgery & OT details updated for {$admission->patient_name}",
                $oldData,
                $admission->toArray()
            );
        });

        if (!empty($validated['postoperative_orders'])) {
            ClinicalDropdownOption::rememberMany(
                ClinicalDropdownOption::TYPE_POSTOP_ORDER,
                ClinicalDropdownOption::extractPostopOrderLines($validated['postoperative_orders']),
                $request->user()?->id
            );
        }

        $nextStep = $request->input('next_step', 'discharge');
        if ($nextStep === 'stay') {
            return redirect()->route('admissions.surgery', $admission)
                ->with('status', 'Surgery / Labour details saved successfully.');
        }
        if ($nextStep === 'preview') {
            return redirect()->route('documents.preview', $admission)
                ->with('status', 'Surgery / Labour details saved successfully.');
        }
        if ($nextStep === 'test-reports') {
            return redirect()->route('admissions.test-reports', $admission)
                ->with('status', 'Surgery details saved. Proceed to Test Reports.');
        }

        return redirect()->route('admissions.discharge', $admission)
            ->with('status', 'Surgery / Labour details saved. Proceed to Discharge Summary.');
    }

    public function editTestReports(Admission $admission): Response
    {
        $this->authorize('update', $admission);
        return Inertia::render('Admissions/TestReports', compact('admission'));
    }

    public function updateTestReports(UpdateTestReportsRequest $request, Admission $admission): RedirectResponse
    {
        $validated = $request->validated();
        $oldData = $admission->toArray();

        $admission->update($validated);

        AuditService::log(
            'admission.test_reports_updated',
            'Admission',
            $admission->id,
            "Test reports / investigations updated for {$admission->patient_name}",
            $oldData,
            $admission->toArray()
        );

        $nextStep = $request->input('next_step', 'surgery');
        if ($nextStep === 'stay') {
            return redirect()->route('admissions.test-reports', $admission)
                ->with('status', 'Test reports saved successfully.');
        }
        if ($nextStep === 'preview') {
            return redirect()->route('documents.preview', $admission)
                ->with('status', 'Test reports saved successfully.');
        }
        if ($nextStep === 'discharge') {
            return redirect()->route('admissions.discharge', $admission)
                ->with('status', 'Test reports saved. Proceed to Discharge Summary.');
        }

        return redirect()->route('admissions.surgery', $admission)
            ->with('status', 'Test reports saved. Proceed to Labour / LSCS / Surgery Notes.');
    }

    public function editDischarge(Admission $admission): Response
    {
        $this->authorize('update', $admission);
        $clinicalStaff = ClinicalStaff::cachedActive();
        $medicationOptions = ClinicalDropdownOption::flatOptionsFor(
            ClinicalDropdownOption::TYPE_MEDICATION
        );

        return Inertia::render(
            'Admissions/Discharge',
            compact('admission', 'clinicalStaff', 'medicationOptions')
        );
    }

    public function updateDischarge(UpdateDischargeRequest $request, Admission $admission): RedirectResponse
    {
        $validated = $request->validated();
        $oldData = $admission->toArray();

        // Stage 4 completion automatically marks the admission as approved and finalized.
        // No separate approval from anyone is required.
        if ($admission->status !== 'generated') {
            $validated['status'] = 'approved';
        }
        if (!$admission->approved_by) {
            $validated['approved_by'] = $request->user()?->id;
            $validated['approved_at'] = now();
        }

        $admission->update($validated);

        if (!empty($validated['medication_orders'])) {
            ClinicalDropdownOption::rememberMany(
                ClinicalDropdownOption::TYPE_MEDICATION,
                ClinicalDropdownOption::extractMedicationNames($validated['medication_orders']),
                $request->user()?->id
            );
        }

        AuditService::log(
            'admission.discharge_updated',
            'Admission',
            $admission->id,
            "Discharge details completed for {$admission->patient_name} (Auto-approved, ready for direct download)",
            $oldData,
            $admission->toArray()
        );

        $nextStep = $request->input('next_step', 'download_ds');

        if ($nextStep === 'stay') {
            return redirect()->route('admissions.discharge', $admission)
                ->with('status', 'Discharge details saved successfully.');
        }

        if ($nextStep === 'preview') {
            return redirect()->route('documents.preview', $admission)
                ->with('status', 'Discharge details saved. Documents are ready for direct download.');
        }

        if ($nextStep === 'download_pack') {
            return redirect()->route('documents.preview', ['admission' => $admission, 'auto_download' => 'pack'])
                ->with('status', 'Discharge completed! Complete Dossier Pack PDF download started.');
        }

        return redirect()->route('documents.preview', ['admission' => $admission, 'auto_download' => 'discharge-summary'])
            ->with('status', 'Discharge completed! Discharge Summary PDF download started.');
    }

    public function createRevision(Request $request, Admission $admission): RedirectResponse
    {
        $this->authorize('createRevision', $admission);

        $request->validate([
            'revision_reason' => ['required', 'string', 'max:1000'],
        ]);

        $reason = $request->input('revision_reason');

        DB::transaction(function () use ($admission, $reason, $request) {
            // Save current state as an immutable revision before unlocking
            $currentRevisionCount = $admission->revisions()->count();
            $newRevisionNumber = $currentRevisionCount + 1;

            DocumentRevision::create([
                'admission_id' => $admission->id,
                'revision_number' => $newRevisionNumber,
                'snapshot_data' => $admission->load('newborns')->toArray(),
                'approved_by' => $admission->approved_by ?? $request->user()->id,
                'approved_at' => $admission->approved_at ?? now(),
                'created_at' => now(),
            ]);

            // Reset status to draft for corrections
            $admission->update([
                'status' => 'draft',
                'rejection_reason' => "Correction requested: {$reason}",
                'approved_by' => null,
                'approved_at' => null,
            ]);

            AuditService::log(
                'admission.revision_started',
                'Admission',
                $admission->id,
                "New revision #{$newRevisionNumber} started by {$request->user()->name}. Reason: {$reason}"
            );
        });

        return redirect()->route('admissions.edit', $admission)
            ->with('status', 'New revision created. You may now modify the clinical records and submit for re-approval.');
    }

    private function resolveAssistedBy(array $validated): array
    {
        if (empty($validated['assisted_by'])) {
            $validated['assisted_by'] = $validated['assisted_surgeon'] ?? ($validated['staff_nurse'] ?? null);
        }

        return $validated;
    }

    private function syncNewborns(Admission $admission, array $newborns, bool $replaceExisting = true): void
    {
        if ($replaceExisting) {
            $admission->newborns()->delete();
        }

        if (!$admission->isDelivery()) {
            return;
        }

        foreach ($newborns as $newborn) {
            $rawDates = is_array($newborn['vaccine_dates'] ?? null) ? $newborn['vaccine_dates'] : [];
            $selected = !empty($newborn['birth_vaccines']) && is_array($newborn['birth_vaccines'])
                ? array_values(array_intersect(Newborn::BIRTH_VACCINES, $newborn['birth_vaccines']))
                : [];

            // Also include any vaccine whose date was picked directly
            foreach (Newborn::BIRTH_VACCINES as $vax) {
                if (!empty($rawDates[$vax]) && !in_array($vax, $selected, true)) {
                    $selected[] = $vax;
                }
            }
            $selected = array_values(array_intersect(Newborn::BIRTH_VACCINES, $selected));

            $cleanDates = [];
            foreach ($selected as $vax) {
                $val = trim((string) ($rawDates[$vax] ?? ''));
                if ($val !== '') {
                    $cleanDates[$vax] = substr($val, 0, 10);
                } elseif (!empty($newborn['vaccine_date'])) {
                    $cleanDates[$vax] = substr((string) $newborn['vaccine_date'], 0, 10);
                }
            }

            $newborn['birth_vaccines'] = !empty($selected) ? $selected : null;
            $newborn['vaccine_dates'] = !empty($cleanDates) ? $cleanDates : null;
            if (empty($newborn['vaccine_date']) && !empty($cleanDates)) {
                $firstDate = reset($cleanDates);
                if (count(array_unique($cleanDates)) === 1) {
                    $newborn['vaccine_date'] = $firstDate;
                }
            }

            if (collect($newborn)->filter(fn ($v) => $v !== null && $v !== '' && $v !== [])->isNotEmpty()) {
                $admission->newborns()->create($newborn);
            }
        }
    }

    /**
     * Export Section 2.2 Clinical & Systemic Examination records (CSV or JSON + phrase frequency analytics).
     */
    public function exportClinicalExam(Request $request): HttpResponse
    {
        $this->authorize('viewAny', Admission::class);

        $exportFormat = strtolower((string) $request->input('export', 'csv'));
        if (!in_array($exportFormat, ['csv', 'json'], true)) {
            $exportFormat = 'csv';
        }
        $onlyFilled = $request->boolean('only_filled', false);

        $query = Admission::query()
            ->select([
                'id',
                'patient_name',
                'uhid',
                'ip_no',
                'mrd_no',
                'age',
                'sex',
                'format',
                'surgery_type',
                'department',
                'consultant',
                'diagnosis',
                'icd_code',
                'procedure_name',
                'procedure_done',
                'vital_bp',
                'vital_pulse',
                'vital_spo2',
                'clinical_history',
                'examination',
                'status',
                'admission_at',
                'discharge_at',
                'updated_at',
            ])
            ->applyDirectoryFilters($request);

        if ($onlyFilled) {
            $query->whereNotNull('examination')
                ->whereRaw("TRIM(examination) <> ''");
        }

        $admissions = $query
            ->latest('admission_at')
            ->latest('id')
            ->get();

        $scopeSuffix = $onlyFilled ? 'filled_only' : 'all';
        $filename = "clinical_examination_2_2_{$scopeSuffix}_" . date('Y-m-d_His') . ".{$exportFormat}";

        AuditService::log(
            'admission.clinical_exam_exported',
            'Admission',
            null,
            "Exported {$admissions->count()} record(s) of 2.2 Clinical & Systemic Examination as " . strtoupper($exportFormat)
            . ($onlyFilled ? ' (only filled)' : ' (all records)')
        );

        if ($exportFormat === 'json') {
            return $this->streamClinicalExamJson($admissions, $request, $onlyFilled, $filename);
        }

        return $this->streamClinicalExamCsv($admissions, $filename);
    }

    private function streamClinicalExamCsv($admissions, string $filename): HttpResponse
    {
        return response()->streamDownload(function () use ($admissions) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM preserves special clinical symbols in Excel
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Admission ID',
                'Patient Name',
                'Age',
                'Sex',
                'UHID',
                'IP No',
                'MRD No',
                'Admission Date',
                'Discharge Date',
                'Format',
                'Workflow',
                'Department',
                'Consultant',
                'Diagnosis',
                'ICD Code',
                'Procedure',
                'Admission BP',
                'Admission Pulse',
                'Admission SpO2',
                '2.1 Clinical History',
                '2.2 Clinical & Systemic Examination',
                'Has 2.2 Examination',
                'Status',
                'Updated At',
            ]);

            foreach ($admissions as $adm) {
                $examText = trim((string) ($adm->examination ?? ''));

                fputcsv($handle, [
                    $adm->id,
                    $adm->patient_name,
                    $adm->age,
                    $adm->sex,
                    $adm->uhid,
                    $adm->ip_no,
                    $adm->resolved_mrd_no,
                    $adm->admission_at ? Carbon::parse($adm->admission_at)->format('d.m.Y h:i A') : '',
                    $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('d.m.Y h:i A') : '',
                    $adm->format,
                    $adm->surgery_type,
                    $adm->department,
                    $adm->consultant,
                    $adm->diagnosis,
                    $adm->icd_code,
                    $adm->procedure_done ?: $adm->procedure_name,
                    $adm->vital_bp,
                    $adm->vital_pulse,
                    $adm->vital_spo2,
                    trim((string) ($adm->clinical_history ?? '')),
                    $examText,
                    $examText !== '' ? 'Yes' : 'No',
                    $adm->status,
                    $adm->updated_at ? Carbon::parse($adm->updated_at)->format('d.m.Y h:i A') : '',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
        ]);
    }

    private function streamClinicalExamJson($admissions, Request $request, bool $onlyFilled, string $filename): HttpResponse
    {
        $lineStats = [];
        $phraseStats = [];
        $byWorkflow = [];
        $byDepartment = [];
        $withExamCount = 0;
        $withHistoryCount = 0;

        $records = $admissions->map(function (Admission $adm) use (
            &$lineStats,
            &$phraseStats,
            &$byWorkflow,
            &$byDepartment,
            &$withExamCount,
            &$withHistoryCount
        ) {
            $examText = trim((string) ($adm->examination ?? ''));
            $historyText = trim((string) ($adm->clinical_history ?? ''));
            $lines = $this->extractClinicalLines($examText);
            $phrases = $this->extractClinicalPhrases($lines);

            if ($examText !== '') {
                $withExamCount++;
            }
            if ($historyText !== '') {
                $withHistoryCount++;
            }

            $workflowKey = $adm->surgery_type ?: 'unspecified';
            $byWorkflow[$workflowKey] = ($byWorkflow[$workflowKey] ?? 0) + 1;

            $deptKey = trim((string) ($adm->department ?? '')) ?: 'Unspecified';
            $byDepartment[$deptKey] = ($byDepartment[$deptKey] ?? 0) + 1;

            foreach (array_unique($lines) as $line) {
                if (!isset($lineStats[$line])) {
                    $lineStats[$line] = [
                        'line' => $line,
                        'count' => 0,
                        'workflows' => [],
                        'departments' => [],
                    ];
                }
                $lineStats[$line]['count']++;
                if (!in_array($workflowKey, $lineStats[$line]['workflows'], true)) {
                    $lineStats[$line]['workflows'][] = $workflowKey;
                }
                if (!in_array($deptKey, $lineStats[$line]['departments'], true)) {
                    $lineStats[$line]['departments'][] = $deptKey;
                }
            }

            foreach (array_unique($phrases) as $phrase) {
                $phraseStats[$phrase] = ($phraseStats[$phrase] ?? 0) + 1;
            }

            return [
                'id' => $adm->id,
                'patient_name' => $adm->patient_name,
                'age' => $adm->age,
                'sex' => $adm->sex,
                'uhid' => $adm->uhid,
                'ip_no' => $adm->ip_no,
                'mrd_no' => $adm->resolved_mrd_no,
                'admission_at' => $adm->admission_at ? Carbon::parse($adm->admission_at)->format('Y-m-d H:i:s') : null,
                'discharge_at' => $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('Y-m-d H:i:s') : null,
                'format' => $adm->format,
                'surgery_type' => $adm->surgery_type,
                'department' => $adm->department,
                'consultant' => $adm->consultant,
                'diagnosis' => $adm->diagnosis,
                'icd_code' => $adm->icd_code,
                'procedure' => $adm->procedure_done ?: $adm->procedure_name,
                'vitals' => [
                    'bp' => $adm->vital_bp,
                    'pulse' => $adm->vital_pulse,
                    'spo2' => $adm->vital_spo2,
                ],
                'clinical_history' => $historyText !== '' ? $historyText : null,
                'examination' => $examText !== '' ? $examText : null,
                'examination_lines' => $lines,
                'examination_phrases' => $phrases,
                'status' => $adm->status,
                'updated_at' => $adm->updated_at ? Carbon::parse($adm->updated_at)->format('Y-m-d H:i:s') : null,
            ];
        })->values();

        usort($lineStats, fn ($a, $b) => $b['count'] <=> $a['count']);
        arsort($phraseStats);
        arsort($byWorkflow);
        arsort($byDepartment);

        $topPhrases = [];
        foreach ($phraseStats as $phrase => $count) {
            $topPhrases[] = ['phrase' => $phrase, 'count' => $count];
        }

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'scope' => $onlyFilled ? 'filled_only' : 'all',
            'filters' => array_filter(
                $request->only(['search', 'status', 'format', 'surgery_type', 'consultant', 'date_from', 'date_to']),
                fn ($v) => $v !== null && $v !== '' && $v !== 'all'
            ),
            'summary' => [
                'total_records' => $admissions->count(),
                'with_examination_count' => $withExamCount,
                'without_examination_count' => $admissions->count() - $withExamCount,
                'with_clinical_history_count' => $withHistoryCount,
                'by_workflow' => $byWorkflow,
                'by_department' => $byDepartment,
                'top_examination_lines' => array_slice($lineStats, 0, 100),
                'top_examination_phrases' => array_slice($topPhrases, 0, 150),
            ],
            'records' => $records,
        ];

        return response()->json(
            $payload,
            200,
            [
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    /**
     * Split clinical examination notes into clean trimmed lines for pattern discovery.
     *
     * @return array<int, string>
     */
    private function extractClinicalLines(string $examText): array
    {
        if ($examText === '') {
            return [];
        }

        $rawLines = preg_split('/\r?\n/', $examText) ?: [];
        $lines = [];
        foreach ($rawLines as $line) {
            $clean = trim(preg_replace('/\s+/', ' ', $line) ?? '');
            if ($clean !== '' && $clean !== '—' && $clean !== '-') {
                $lines[] = $clean;
            }
        }

        return $lines;
    }

    /**
     * Extract atomic clinical phrases from delimited examination lines while stripping O/E prefixes.
     *
     * @param  array<int, string>  $lines
     * @return array<int, string>
     */
    private function extractClinicalPhrases(array $lines): array
    {
        $phrases = [];
        foreach ($lines as $line) {
            $parts = preg_split('/\s*\|\s*|\s*;\s*|\s*,\s*/', $line) ?: [];
            foreach ($parts as $part) {
                $clean = trim((string) preg_replace('/^O\/E\s*[:–-]?\s*/i', '', trim($part)));
                $clean = trim($clean, " \t\n\r\0\x0B.;");
                if ($clean !== '' && $clean !== '—' && $clean !== '-') {
                    $phrases[] = $clean;
                }
            }
        }

        return $phrases;
    }
}
