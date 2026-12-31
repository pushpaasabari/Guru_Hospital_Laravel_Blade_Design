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
use App\Models\ProcedureTemplate;
use App\Services\AuditService;
use App\Support\AdmissionInputNormalizer;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use App\Support\CsvSanitizer;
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

        return Inertia::render('Admissions/Index', Admission::buildDirectoryListing($request, 25));
    }

    /**
     * JSON endpoint for real-time archive search, filtering, sorting, and pagination without page reloads.
     */
    public function directory(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('viewAny', Admission::class);

        if ($request->boolean('all')) {
            return response()->json(Admission::buildDirectoryRowsPayload($request, false));
        }

        return response()->json(Admission::buildDirectoryListing($request, 25));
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

        $validated = $this->clearMedicalDisallowedFields($validated);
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

        $defaultRedirect = $admission->isCancelled() ? 'index' : 'clinical';
        $redirectTo = $request->input('redirect_to', $request->input('next_step', $defaultRedirect));
        if ($redirectTo === 'index') {
            $statusMsg = $admission->isCancelled()
                ? 'Cancelled admission saved. Discharge date and further stages are not required.'
                : 'Admission details saved successfully.';

            return redirect()->route('admissions.index')
                ->with('status', $statusMsg);
        }
        if ($redirectTo === 'stay') {
            return redirect()->route('admissions.edit', $admission)
                ->with('status', $admission->isCancelled()
                    ? 'Cancelled admission saved. Discharge date and further stages are not required.'
                    : 'Admission details saved successfully.');
        }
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

        $validated = $this->clearMedicalDisallowedFields($validated, $admission);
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

        $nextStep = $request->input('next_step', $admission->isCancelled() ? 'index' : 'clinical');
        if ($nextStep === 'index') {
            return redirect()->route('admissions.index')
                ->with('status', $admission->isCancelled()
                    ? 'Cancelled admission updated. Discharge date and further stages are not required.'
                    : 'Admission details updated successfully.');
        }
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
        $procedureTemplates = ProcedureTemplate::cachedActive();

        return Inertia::render(
            'Admissions/Surgery',
            compact('admission', 'clinicalStaff', 'anesthesiaTypes', 'postopOrderGroups', 'procedureTemplates')
        );
    }

    public function updateSurgery(UpdateSurgeryRequest $request, Admission $admission): RedirectResponse
    {
        $validated = $request->validated();
        $newborns = $validated['newborns'] ?? [];
        unset($validated['newborns']);

        $validated = $this->clearMedicalDisallowedFields($validated, $admission);
        $validated = $this->resolveAssistedBy($validated);
        $oldData = $admission->toArray();

        $previousBirthSig = $this->birthPromptSignature($admission->newborns()->get());

        $updatedNewborns = DB::transaction(function () use ($admission, $validated, $newborns, $oldData) {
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

            return $admission->newborns()->orderBy('id')->get();
        });

        $newBirthSig = $this->birthPromptSignature($updatedNewborns);
        $hasEnteredBirth = $admission->isDelivery() && $updatedNewborns->contains(function (Newborn $nb) {
            return trim((string) $nb->sex) !== ''
                || $nb->birth_at !== null
                || ($nb->birth_weight_kg !== null && (float) $nb->birth_weight_kg > 0);
        });

        if ($hasEnteredBirth && $newBirthSig !== $previousBirthSig) {
            $request->session()->flash('birth_whatsapp_prompt', [
                'prompt_id' => uniqid('birth_', true),
                'admission' => [
                    'id' => $admission->id,
                    'patient_name' => $admission->patient_name,
                    'uhid' => $admission->uhid,
                    'ip_no' => $admission->ip_no,
                    'age' => $admission->age,
                    'sex' => $admission->sex,
                    'contact' => $admission->contact,
                    'attender_name' => $admission->attender_name,
                    'attender_relation' => $admission->attender_relation,
                    'address_line1' => $admission->address_line1,
                    'address_line2' => $admission->address_line2,
                    'address_line3' => $admission->address_line3,
                    'address' => $admission->address,
                    'picme_no' => $admission->picme_no,
                    'vhn_name' => $admission->vhn_name,
                    'phc' => $admission->phc,
                    'procedure_done' => $admission->procedure_done,
                    'procedure_name' => $admission->procedure_name,
                    'surgeon' => $admission->surgeon,
                    'consultant' => $admission->consultant,
                    'pediatrician_name' => $admission->pediatrician_name,
                ],
                'newborns' => $updatedNewborns->map(fn (Newborn $nb) => [
                    'id' => $nb->id,
                    'sex' => $nb->sex,
                    'birth_at' => $nb->birth_at?->toIso8601String(),
                    'birth_weight_kg' => $nb->birth_weight_kg,
                    'discharge_weight_kg' => $nb->discharge_weight_kg,
                    'apgar_1_min' => $nb->apgar_1_min,
                    'apgar_5_min' => $nb->apgar_5_min,
                    'birth_vaccines' => $nb->birth_vaccines,
                    'vaccine_date' => $nb->vaccine_date?->toDateString(),
                    'vaccine_dates' => $nb->vaccine_dates,
                ])->values()->all(),
            ]);
        }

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
        $procedureTemplates = ProcedureTemplate::cachedActive();

        return Inertia::render(
            'Admissions/Discharge',
            compact('admission', 'clinicalStaff', 'medicationOptions', 'procedureTemplates')
        );
    }

    public function updateDischarge(UpdateDischargeRequest $request, Admission $admission): RedirectResponse
    {
        $validated = $request->validated();
        $validated = $this->clearMedicalDisallowedFields($validated, $admission);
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

    private function clearMedicalDisallowedFields(array $validated, ?Admission $admission = null): array
    {
        $workflow = $validated['surgery_type'] ?? $admission?->surgery_type;
        if ($workflow === Admission::WORKFLOW_MEDICAL) {
            $validated['surgeon'] = null;
            $validated['assisted_surgeon'] = null;
            $validated['stent_removal_date'] = null;
        }

        return $validated;
    }

    private function resolveAssistedBy(array $validated): array
    {
        if (empty($validated['assisted_by'])) {
            $validated['assisted_by'] = $validated['assisted_surgeon'] ?? ($validated['staff_nurse'] ?? null);
        }

        return $validated;
    }

    private function birthPromptSignature($newborns): string
    {
        return collect($newborns)
            ->map(fn (Newborn $nb) => implode('|', [
                strtolower(trim((string) $nb->sex)),
                $nb->birth_at?->format('Y-m-d H:i') ?? '',
                $nb->birth_weight_kg !== null ? number_format((float) $nb->birth_weight_kg, 2, '.', '') : '',
            ]))
            ->filter(fn (string $sig) => $sig !== '||')
            ->implode(';');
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

        ['format' => $exportFormat, 'only_filled' => $onlyFilled, 'scope' => $scopeSuffix, 'filters' => $filters] =
            $this->resolveExportRequest($request);

        $admissions = $this->queryFilteredAdmissionsForExport(
            $request,
            [
                'id', 'patient_name', 'uhid', 'ip_no', 'mrd_no', 'age', 'sex',
                'format', 'surgery_type', 'department', 'consultant', 'diagnosis',
                'icd_code', 'procedure_name', 'procedure_done', 'vital_bp',
                'vital_pulse', 'vital_spo2', 'clinical_history', 'examination',
                'status', 'admission_at', 'discharge_at', 'updated_at',
            ],
            $onlyFilled ? function ($query) {
                $query->whereNotNull('examination')
                    ->whereRaw("TRIM(examination) <> ''");
            } : null
        );

        $filename = "clinical_examination_2_2_{$scopeSuffix}_" . date('Y-m-d_His') . ".{$exportFormat}";

        AuditService::log(
            'admission.clinical_exam_exported',
            'Admission',
            null,
            "Exported {$admissions->count()} record(s) of 2.2 Clinical & Systemic Examination as " . strtoupper($exportFormat)
            . ($onlyFilled ? ' (only filled)' : ' (all records)')
        );

        if ($exportFormat === 'json') {
            return $this->streamClinicalExamJson($admissions, $filters, $scopeSuffix, $filename);
        }

        return $this->streamBomCsvDownload(
            $filename,
            [
                'Admission ID', 'Patient Name', 'Age', 'Sex', 'UHID', 'IP No', 'MRD No',
                'Admission Date', 'Discharge Date', 'Format', 'Workflow', 'Department',
                'Consultant', 'Diagnosis', 'ICD Code', 'Procedure', 'Admission BP',
                'Admission Pulse', 'Admission SpO2', '2.1 Clinical History',
                '2.2 Clinical & Systemic Examination', 'Has 2.2 Examination',
                'Status', 'Updated At',
            ],
            $admissions,
            function (Admission $adm) {
                $examText = trim((string) ($adm->examination ?? ''));

                return [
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
                ];
            }
        );
    }

    /**
     * Export Section 4.3 Operative Narrative & Clinical Findings along with Procedure / Surgery Name and Procedure Done.
     */
    public function exportOperativeNotes(Request $request): HttpResponse
    {
        $this->authorize('viewAny', Admission::class);

        ['format' => $exportFormat, 'only_filled' => $onlyFilled, 'scope' => $scopeSuffix, 'filters' => $filters] =
            $this->resolveExportRequest($request);

        $admissions = $this->queryFilteredAdmissionsForExport(
            $request,
            [
                'id', 'patient_name', 'age', 'sex', 'uhid', 'ip_no', 'mrd_no',
                'admission_at', 'procedure_at', 'discharge_at', 'format', 'surgery_type',
                'department', 'consultant', 'diagnosis', 'icd_code', 'procedure_name',
                'procedure_done', 'surgeon', 'assisted_surgeon', 'anaesthetist',
                'anaesthesia_type', 'procedure_note', 'incision', 'findings',
                'blood_loss_ml', 'complications', 'specimen', 'drain',
                'stent_removal_date', 'status', 'updated_at',
            ],
            $onlyFilled ? function ($query) {
                $query->where(function ($q) {
                    $q->whereRaw("TRIM(COALESCE(procedure_note, '')) <> ''")
                        ->orWhereRaw("TRIM(COALESCE(findings, '')) <> ''")
                        ->orWhereRaw("TRIM(COALESCE(incision, '')) <> ''");
                });
            } : null
        );

        $filename = "operative_narrative_4_3_{$scopeSuffix}_" . date('Y-m-d_His') . ".{$exportFormat}";

        AuditService::log(
            'admission.operative_notes_exported',
            'Admission',
            null,
            "Exported {$admissions->count()} record(s) of 4.3 Operative Narrative & Clinical Findings as " . strtoupper($exportFormat)
            . ($onlyFilled ? ' (only filled)' : ' (all records)')
        );

        if ($exportFormat === 'json') {
            return $this->streamOperativeNotesJson($admissions, $filters, $scopeSuffix, $filename);
        }

        return $this->streamBomCsvDownload(
            $filename,
            [
                'Admission ID', 'Patient Name', 'Age', 'Sex', 'UHID', 'IP No', 'MRD No',
                'Admission Date', 'Procedure / Surgery Date', 'Discharge Date',
                'Format', 'Workflow', 'Department', 'Consultant', 'Diagnosis', 'ICD Code',
                'Procedure / Surgery Name', 'Procedure Done / Operation Summary',
                '4.3 Detailed Operative Procedure Note', 'Incision', 'Operative Findings',
                'Blood Loss (ml)', 'Complications', 'Specimen Sent', 'Drain Placed',
                'Surgeon', 'Assisted Surgeon', 'Anaesthetist', 'Anaesthesia Type',
                'Stent Removal Date', 'Has 4.3 Operative Narrative', 'Status', 'Updated At',
            ],
            $admissions,
            function (Admission $adm) {
                $noteText = trim((string) ($adm->procedure_note ?? ''));
                $findingsText = trim((string) ($adm->findings ?? ''));
                $incisionText = trim((string) ($adm->incision ?? ''));
                $hasOperativeSection = $noteText !== '' || $findingsText !== '' || $incisionText !== '';

                return [
                    $adm->id,
                    $adm->patient_name,
                    $adm->age,
                    $adm->sex,
                    $adm->uhid,
                    $adm->ip_no,
                    $adm->resolved_mrd_no,
                    $adm->admission_at ? Carbon::parse($adm->admission_at)->format('d.m.Y h:i A') : '',
                    $adm->procedure_at ? Carbon::parse($adm->procedure_at)->format('d.m.Y h:i A') : '',
                    $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('d.m.Y h:i A') : '',
                    $adm->format,
                    $adm->surgery_type,
                    $adm->department,
                    $adm->consultant,
                    $adm->diagnosis,
                    $adm->icd_code,
                    trim((string) ($adm->procedure_name ?? '')),
                    trim((string) ($adm->procedure_done ?? '')),
                    $noteText,
                    $incisionText,
                    $findingsText,
                    $adm->blood_loss_ml !== null ? (string) $adm->blood_loss_ml : '',
                    trim((string) ($adm->complications ?? '')),
                    trim((string) ($adm->specimen ?? '')),
                    trim((string) ($adm->drain ?? '')),
                    trim((string) ($adm->surgeon ?? '')),
                    trim((string) ($adm->assisted_surgeon ?? '')),
                    trim((string) ($adm->anaesthetist ?? '')),
                    trim((string) ($adm->anaesthesia_type ?? '')),
                    $adm->stent_removal_date ? Carbon::parse($adm->stent_removal_date)->format('d.m.Y') : '',
                    $hasOperativeSection ? 'Yes' : 'No',
                    $adm->status,
                    $adm->updated_at ? Carbon::parse($adm->updated_at)->format('d.m.Y h:i A') : '',
                ];
            }
        );
    }

    /**
     * @return array{format: string, only_filled: bool, scope: string, filters: array<string, mixed>}
     */
    private function resolveExportRequest(Request $request): array
    {
        $exportFormat = strtolower((string) $request->input('export', 'csv'));
        if (!in_array($exportFormat, ['csv', 'json'], true)) {
            $exportFormat = 'csv';
        }
        $onlyFilled = $request->boolean('only_filled', false);

        return [
            'format' => $exportFormat,
            'only_filled' => $onlyFilled,
            'scope' => $onlyFilled ? 'filled_only' : 'all',
            'filters' => array_filter(
                $request->only(['search', 'status', 'format', 'surgery_type', 'consultant', 'date_from', 'date_to']),
                fn ($v) => $v !== null && $v !== '' && $v !== 'all'
            ),
        ];
    }

    private function queryFilteredAdmissionsForExport(Request $request, array $columns, ?callable $filledScope = null)
    {
        $query = Admission::query()
            ->select($columns)
            ->applyDirectoryFilters($request);

        if ($filledScope !== null) {
            $filledScope($query);
        }

        return $query
            ->latest('admission_at')
            ->latest('id')
            ->get();
    }

    private function streamBomCsvDownload(string $filename, array $headers, iterable $rows, callable $mapRow): HttpResponse
    {
        return response()->streamDownload(function () use ($headers, $rows, $mapRow) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM preserves special clinical symbols in Excel
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, CsvSanitizer::row($headers));

            foreach ($rows as $row) {
                fputcsv($handle, CsvSanitizer::row($mapRow($row)));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
        ]);
    }

    private function jsonExportResponse(string $filename, array $payload): HttpResponse
    {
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

    private function streamClinicalExamJson($admissions, array $filters, string $scope, string $filename): HttpResponse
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

            [$workflowKey, $deptKey] = $this->tallyWorkflowAndDepartment($adm, $byWorkflow, $byDepartment);
            $this->accumulateLineStats($lineStats, $lines, $workflowKey, $deptKey);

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
        arsort($byWorkflow);
        arsort($byDepartment);

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'scope' => $scope,
            'filters' => $filters,
            'summary' => [
                'total_records' => $admissions->count(),
                'with_examination_count' => $withExamCount,
                'without_examination_count' => $admissions->count() - $withExamCount,
                'with_clinical_history_count' => $withHistoryCount,
                'by_workflow' => $byWorkflow,
                'by_department' => $byDepartment,
                'top_examination_lines' => array_slice($lineStats, 0, 100),
                'top_examination_phrases' => $this->sortFrequencyMap($phraseStats, 'phrase', 150),
            ],
            'records' => $records,
        ];

        return $this->jsonExportResponse($filename, $payload);
    }

    private function streamOperativeNotesJson($admissions, array $filters, string $scope, string $filename): HttpResponse
    {
        $noteLineStats = [];
        $findingsPhraseStats = [];
        $procedureNameStats = [];
        $procedureDoneStats = [];
        $incisionStats = [];
        $byWorkflow = [];
        $byDepartment = [];
        $withOperativeNoteCount = 0;
        $withFindingsCount = 0;
        $withSection43Count = 0;
        $withProcedureNameCount = 0;
        $withProcedureDoneCount = 0;

        $records = $admissions->map(function (Admission $adm) use (
            &$noteLineStats,
            &$findingsPhraseStats,
            &$procedureNameStats,
            &$procedureDoneStats,
            &$incisionStats,
            &$byWorkflow,
            &$byDepartment,
            &$withOperativeNoteCount,
            &$withFindingsCount,
            &$withSection43Count,
            &$withProcedureNameCount,
            &$withProcedureDoneCount
        ) {
            $procedureName = trim((string) ($adm->procedure_name ?? ''));
            $procedureDone = trim((string) ($adm->procedure_done ?? ''));
            $noteText = trim((string) ($adm->procedure_note ?? ''));
            $incisionText = trim((string) ($adm->incision ?? ''));
            $findingsText = trim((string) ($adm->findings ?? ''));
            $noteLines = $this->extractClinicalLines($noteText);
            $findingsPhrases = $this->extractClinicalPhrases($this->extractClinicalLines($findingsText));
            $hasOperativeSection = $noteText !== '' || $findingsText !== '' || $incisionText !== '';

            if ($noteText !== '') {
                $withOperativeNoteCount++;
            }
            if ($findingsText !== '') {
                $withFindingsCount++;
            }
            if ($hasOperativeSection) {
                $withSection43Count++;
            }
            if ($procedureName !== '') {
                $withProcedureNameCount++;
                $procedureNameStats[$procedureName] = ($procedureNameStats[$procedureName] ?? 0) + 1;
            }
            if ($procedureDone !== '') {
                $withProcedureDoneCount++;
                $procedureDoneStats[$procedureDone] = ($procedureDoneStats[$procedureDone] ?? 0) + 1;
            }
            if ($incisionText !== '') {
                $incisionStats[$incisionText] = ($incisionStats[$incisionText] ?? 0) + 1;
            }

            [$workflowKey, $deptKey] = $this->tallyWorkflowAndDepartment($adm, $byWorkflow, $byDepartment);
            $this->accumulateLineStats($noteLineStats, $noteLines, $workflowKey, $deptKey);

            foreach (array_unique($findingsPhrases) as $phrase) {
                $findingsPhraseStats[$phrase] = ($findingsPhraseStats[$phrase] ?? 0) + 1;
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
                'procedure_at' => $adm->procedure_at ? Carbon::parse($adm->procedure_at)->format('Y-m-d H:i:s') : null,
                'discharge_at' => $adm->discharge_at ? Carbon::parse($adm->discharge_at)->format('Y-m-d H:i:s') : null,
                'format' => $adm->format,
                'surgery_type' => $adm->surgery_type,
                'department' => $adm->department,
                'consultant' => $adm->consultant,
                'diagnosis' => $adm->diagnosis,
                'icd_code' => $adm->icd_code,
                'procedure_name' => $procedureName !== '' ? $procedureName : null,
                'procedure_done' => $procedureDone !== '' ? $procedureDone : null,
                'procedure_note' => $noteText !== '' ? $noteText : null,
                'procedure_note_lines' => $noteLines,
                'incision' => $incisionText !== '' ? $incisionText : null,
                'findings' => $findingsText !== '' ? $findingsText : null,
                'findings_phrases' => $findingsPhrases,
                'blood_loss_ml' => $adm->blood_loss_ml !== null ? (float) $adm->blood_loss_ml : null,
                'complications' => trim((string) ($adm->complications ?? '')) ?: null,
                'specimen' => trim((string) ($adm->specimen ?? '')) ?: null,
                'drain' => trim((string) ($adm->drain ?? '')) ?: null,
                'stent_removal_date' => $adm->stent_removal_date ? Carbon::parse($adm->stent_removal_date)->format('Y-m-d') : null,
                'surgical_team' => [
                    'surgeon' => trim((string) ($adm->surgeon ?? '')) ?: null,
                    'assisted_surgeon' => trim((string) ($adm->assisted_surgeon ?? '')) ?: null,
                    'anaesthetist' => trim((string) ($adm->anaesthetist ?? '')) ?: null,
                    'anaesthesia_type' => trim((string) ($adm->anaesthesia_type ?? '')) ?: null,
                ],
                'has_4_3_operative_narrative' => $hasOperativeSection,
                'status' => $adm->status,
                'updated_at' => $adm->updated_at ? Carbon::parse($adm->updated_at)->format('Y-m-d H:i:s') : null,
            ];
        })->values();

        usort($noteLineStats, fn ($a, $b) => $b['count'] <=> $a['count']);
        arsort($byWorkflow);
        arsort($byDepartment);

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'scope' => $scope,
            'filters' => $filters,
            'summary' => [
                'total_records' => $admissions->count(),
                'with_operative_note_count' => $withOperativeNoteCount,
                'with_findings_count' => $withFindingsCount,
                'with_4_3_section_count' => $withSection43Count,
                'without_4_3_section_count' => $admissions->count() - $withSection43Count,
                'with_procedure_name_count' => $withProcedureNameCount,
                'with_procedure_done_count' => $withProcedureDoneCount,
                'by_workflow' => $byWorkflow,
                'by_department' => $byDepartment,
                'top_procedure_names' => $this->sortFrequencyMap($procedureNameStats, 'procedure_name', 100),
                'top_procedures_done' => $this->sortFrequencyMap($procedureDoneStats, 'procedure_done', 100),
                'top_incisions' => $this->sortFrequencyMap($incisionStats, 'incision', 50),
                'top_operative_note_lines' => array_slice($noteLineStats, 0, 100),
                'top_findings_phrases' => $this->sortFrequencyMap($findingsPhraseStats, 'phrase', 150),
            ],
            'records' => $records,
        ];

        return $this->jsonExportResponse($filename, $payload);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function tallyWorkflowAndDepartment(Admission $adm, array &$byWorkflow, array &$byDepartment): array
    {
        $workflowKey = $adm->surgery_type ?: 'unspecified';
        $byWorkflow[$workflowKey] = ($byWorkflow[$workflowKey] ?? 0) + 1;

        $deptKey = trim((string) ($adm->department ?? '')) ?: 'Unspecified';
        $byDepartment[$deptKey] = ($byDepartment[$deptKey] ?? 0) + 1;

        return [$workflowKey, $deptKey];
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function accumulateLineStats(array &$lineStats, array $lines, string $workflowKey, string $deptKey): void
    {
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
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<int, array<string, mixed>>
     */
    private function sortFrequencyMap(array $counts, string $keyName, int $limit): array
    {
        arsort($counts);
        $list = [];
        foreach (array_slice($counts, 0, $limit, true) as $label => $count) {
            $list[] = [$keyName => $label, 'count' => $count];
        }

        return $list;
    }

    /**
     * Split clinical or operative notes into clean trimmed lines for pattern discovery.
     *
     * @return array<int, string>
     */
    private function extractClinicalLines(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $rawLines = preg_split('/\r?\n/', $text) ?: [];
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
     * Extract atomic clinical phrases from delimited text lines while stripping O/E prefixes.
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
