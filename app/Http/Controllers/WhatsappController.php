<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\WhatsappBroadcast;
use App\Models\WhatsappBroadcastRecipient;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappReminderSetting;
use App\Models\WhatsappTemplate;
use App\Services\AuditService;
use App\Services\DatabaseBackupService;
use App\Services\DocumentPackPdfService;
use App\Services\WhatsappAutoReminderService;
use App\Services\WhatsappBridgeService;
use App\Services\WhatsappBroadcastService;
use App\Support\SecurityInputSanitizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WhatsappController extends Controller
{
    private const BLOCKED_ATTACHMENT_EXTENSIONS = [
        'php', 'phtml', 'phar', 'js', 'mjs', 'cjs', 'html', 'htm', 'svg',
        'exe', 'dll', 'bat', 'cmd', 'sh', 'bash', 'ps1',
    ];

    /** @var array<string, bool> */
    private array $attachmentExistsCache = [];

    public function index(
        Request $request,
        WhatsappBridgeService $bridge,
        WhatsappBroadcastService $broadcastService,
        WhatsappAutoReminderService $reminderService
    ): Response {
        $search = trim((string) $request->query('search', ''));
        $categoryFilter = trim((string) $request->query('category', 'all'));
        if ($categoryFilter !== 'all' && !in_array($categoryFilter, WhatsappMessageLog::CATEGORIES, true)) {
            $categoryFilter = 'all';
        }

        $todayStart = Carbon::today(config('app.timezone') ?: 'Asia/Kolkata')->startOfDay();

        $metrics = [
            'total_sent' => WhatsappMessageLog::count(),
            'sent_today' => WhatsappMessageLog::where('launched_at', '>=', $todayStart)->count(),
            'discharge_intimations' => WhatsappMessageLog::where('category', WhatsappMessageLog::CATEGORY_DISCHARGE)->count(),
            'follow_up_reminders' => WhatsappMessageLog::where('category', WhatsappMessageLog::CATEGORY_FOLLOW_UP)->count(),
            'greetings_sent' => WhatsappMessageLog::where('category', WhatsappMessageLog::CATEGORY_GREETING)->count(),
            'custom_messages' => WhatsappMessageLog::where('category', WhatsappMessageLog::CATEGORY_CUSTOM)->count(),
        ];

        $logs = WhatsappMessageLog::query()
            ->with(['user:id,name', 'admission:id,patient_name,uhid,ip_no'])
            ->when($categoryFilter !== 'all', fn ($q) => $q->where('category', $categoryFilter))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('patient_name', 'like', $like)
                        ->orWhere('phone_raw', 'like', $like)
                        ->orWhere('phone_normalized', 'like', $like)
                        ->orWhere('message_text', 'like', $like);
                });
            })
            ->latest('launched_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (WhatsappMessageLog $log) => $this->formatLog($log));

        $prefillAdmissionId = $request->query('admission_id') ? (int) $request->query('admission_id') : null;
        $recentPatients = $this->queryPatients(null, 80, $prefillAdmissionId);

        $isAdmin = $request->user()?->isAdmin() ?? false;
        $activeBroadcast = null;
        $recentBroadcasts = [];
        $broadcastConsultants = [];
        $reminderSettings = null;
        $tomorrowRemindersPreview = null;
        $schedulerActive = false;

        if ($isAdmin) {
            $heartbeat = DatabaseBackupService::lastSchedulerHeartbeatAt();
            if ($heartbeat) {
                try {
                    $schedulerActive = Carbon::parse($heartbeat)->gte(now()->subMinutes(15));
                } catch (\Throwable) {
                    $schedulerActive = false;
                }
            }
            $activeModel = WhatsappBroadcast::query()
                ->with('user:id,name')
                ->whereIn('status', [WhatsappBroadcast::STATUS_RUNNING, WhatsappBroadcast::STATUS_PAUSED])
                ->latest('id')
                ->first();

            $activeBroadcast = $activeModel ? $broadcastService->formatBroadcast($activeModel) : null;
            $recentBroadcasts = WhatsappBroadcast::query()
                ->with('user:id,name')
                ->latest('id')
                ->limit(15)
                ->get()
                ->map(fn (WhatsappBroadcast $b) => $broadcastService->formatBroadcast($b))
                ->all();
            $broadcastConsultants = $broadcastService->availableConsultants();

            $settingModel = WhatsappReminderSetting::current();
            $reminderSettings = $settingModel->toFrontendArray();
            $tz = $settingModel->timezone ?: (config('app.timezone') ?: 'Asia/Kolkata');
            $tomorrowIso = Carbon::now($tz)->addDay()->toDateString();
            $preview = $reminderService->previewForDate($tomorrowIso, $settingModel);
            unset($preview['items']);
            $tomorrowRemindersPreview = $preview;
        }

        $whatsappTemplates = WhatsappTemplate::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (WhatsappTemplate $tpl) => $tpl->toFrontendArray())
            ->values()
            ->all();

        return Inertia::render('Whatsapp/Index', [
            'logs' => $logs,
            'metrics' => $metrics,
            'filters' => [
                'search' => $search,
                'category' => $categoryFilter,
            ],
            'recentPatients' => $recentPatients,
            'prefillAdmissionId' => $prefillAdmissionId,
            'bridgeStatus' => $bridge->getStatus(),
            'isAdmin' => $isAdmin,
            'activeBroadcast' => $activeBroadcast,
            'recentBroadcasts' => $recentBroadcasts,
            'broadcastConsultants' => $broadcastConsultants,
            'whatsappTemplates' => $whatsappTemplates,
            'reminderSettings' => $reminderSettings,
            'tomorrowRemindersPreview' => $tomorrowRemindersPreview,
            'schedulerActive' => $schedulerActive,
        ]);
    }

    public function bridgeStatus(WhatsappBridgeService $bridge): JsonResponse
    {
        return response()->json($bridge->getStatus());
    }

    public function bridgeConnect(Request $request, WhatsappBridgeService $bridge): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Only administrators can link the hospital WhatsApp device.');

        $status = $bridge->connectAndGetQr();

        AuditService::log(
            'whatsapp.bridge_connect',
            'WhatsappBridge',
            null,
            'Initiated WhatsApp Web QR linking session (status: ' . ($status['status'] ?? 'unknown') . ')'
        );

        return response()->json($status, !empty($status['bridge_running']) ? 200 : 503);
    }

    public function bridgeLogout(Request $request, WhatsappBridgeService $bridge): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Only administrators can unlink the hospital WhatsApp device.');

        $status = $bridge->logout();

        AuditService::log(
            'whatsapp.bridge_logout',
            'WhatsappBridge',
            null,
            'Unlinked WhatsApp device session'
        );

        return response()->json($status);
    }

    public function bridgeChats(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'chats' => [],
            'status' => 'hospital_only',
        ]);
    }

    public function bridgeGroups(Request $request, WhatsappBridgeService $bridge): JsonResponse
    {
        $this->ensureAdmin($request);
        $result = $bridge->listGroups();

        return response()->json($result, !empty($result['ok']) ? 200 : 409);
    }

    public function bridgeMessages(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'phone' => WhatsappMessageLog::normalizeIndianPhone((string) $request->query('phone', '')),
            'messages' => [],
        ]);
    }

    public function patients(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        return response()->json([
            'ok' => true,
            'patients' => $this->queryPatients($search !== '' ? $search : null, 80),
        ]);
    }

    public function patientMessages(Request $request): JsonResponse
    {
        $admissionId = $request->query('admission_id') ? (int) $request->query('admission_id') : null;
        $phoneRaw = trim((string) $request->query('phone', ''));
        $phoneNormalized = WhatsappMessageLog::normalizeIndianPhone($phoneRaw);

        if ($admissionId) {
            $admission = Admission::findOrFail($admissionId);
            $this->authorize('view', $admission);
            if ($phoneNormalized === '' && $admission->contact) {
                $phoneNormalized = WhatsappMessageLog::normalizeIndianPhone($admission->contact);
            }
        }

        if (!$admissionId && $phoneNormalized === '') {
            return response()->json(['ok' => true, 'messages' => []]);
        }

        $logs = WhatsappMessageLog::query()
            ->with(['user:id,name', 'admission:id,patient_name,uhid,ip_no'])
            ->where(function ($q) use ($admissionId, $phoneNormalized) {
                if ($admissionId) {
                    $q->where('admission_id', $admissionId);
                }
                if ($phoneNormalized !== '') {
                    if ($admissionId) {
                        $q->orWhere('phone_normalized', $phoneNormalized);
                    } else {
                        $q->where('phone_normalized', $phoneNormalized);
                    }
                }
            })
            ->orderBy('launched_at')
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->map(fn (WhatsappMessageLog $log) => $this->formatLog($log))
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'messages' => $logs,
        ]);
    }

    /**
     * Query Hospital Admissions formatted for the sidebar/auto-fill with hospital send counters.
     *
     * @return array<int, array<string, mixed>>
     */
    private function queryPatients(?string $search = null, int $limit = 80, ?int $ensureAdmissionId = null): array
    {
        $columns = [
            'id', 'patient_name', 'uhid', 'ip_no', 'age', 'sex',
            'attender_name', 'attender_relation', 'address', 'address_line1',
            'address_line2', 'address_line3', 'contact', 'picme_no',
            'vhn_name', 'phc', 'diagnosis', 'findings', 'procedure_done',
            'procedure_name', 'discharge_condition', 'consultant',
            'follow_up', 'suture_removal_date', 'stent_removal_date',
            'discharge_at', 'admission_at',
        ];

        $rows = Admission::query()
            ->when($search !== null && $search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('patient_name', 'like', $like)
                        ->orWhere('uhid', 'like', $like)
                        ->orWhere('ip_no', 'like', $like)
                        ->orWhere('contact', 'like', $like)
                        ->orWhere('consultant', 'like', $like);
                });
            })
            ->latest('id')
            ->limit($limit)
            ->get($columns);

        if ($ensureAdmissionId && !$rows->contains('id', $ensureAdmissionId)) {
            $prefilled = Admission::query()->whereKey($ensureAdmissionId)->first($columns);
            if ($prefilled) {
                $rows->prepend($prefilled);
            }
        }

        $ids = $rows->pluck('id')->all();
        $stats = $ids
            ? WhatsappMessageLog::query()
                ->whereIn('admission_id', $ids)
                ->selectRaw('admission_id, COUNT(*) as sent_count, MAX(launched_at) as last_sent_at')
                ->groupBy('admission_id')
                ->get()
                ->keyBy('admission_id')
            : collect();

        return $rows->map(function (Admission $adm) use ($stats) {
            $arr = $adm->toArray();
            $st = $stats->get($adm->id);
            $arr['phone_normalized'] = WhatsappMessageLog::normalizeIndianPhone($adm->contact);
            $arr['sent_count'] = $st ? (int) $st->sent_count : 0;
            $arr['last_sent_at'] = $st?->last_sent_at ? Carbon::parse($st->last_sent_at)->toIso8601String() : null;
            return $arr;
        })->values()->all();
    }

    public function sendDirect(
        Request $request,
        WhatsappBridgeService $bridge,
        DocumentPackPdfService $pdfService
    ): JsonResponse {
        abort_unless($request->user()?->canEditAdmissions(), 403, 'You do not have permission to send WhatsApp messages.');

        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'message_text' => ['nullable', 'string', 'max:4000'],
            'category' => ['required', Rule::in(WhatsappMessageLog::CATEGORIES)],
            'admission_id' => ['nullable', 'integer', 'exists:admissions,id'],
            'patient_name' => ['nullable', 'string', 'max:200'],
            'source' => ['nullable', 'string', 'max:60'],
            'attach_pdf' => ['nullable', Rule::in(['', 'discharge-summary', 'pack'])],
            'attachment' => ['nullable', 'file', 'max:15360', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt,zip'],
        ]);

        $phoneRaw = SecurityInputSanitizer::cleanText($validated['phone'], 40);
        $phoneNormalized = WhatsappMessageLog::normalizeIndianPhone($phoneRaw);

        if ($phoneNormalized === '') {
            throw ValidationException::withMessages([
                'phone' => 'Enter a valid 10-digit mobile number or international WhatsApp number.',
            ]);
        }

        $cleanMessage = SecurityInputSanitizer::cleanMultilineText((string) ($validated['message_text'] ?? ''), 4000);
        $attachPdf = trim((string) ($validated['attach_pdf'] ?? ''));
        $uploadedFile = $request->file('attachment');

        if ($cleanMessage === '' && $attachPdf === '' && !$uploadedFile) {
            throw ValidationException::withMessages([
                'message_text' => 'Enter a message or attach a document before sending.',
            ]);
        }

        $admission = null;
        if (!empty($validated['admission_id'])) {
            $admission = Admission::with(['newborns', 'creator', 'approver'])->findOrFail($validated['admission_id']);
            $this->authorize('view', $admission);
        }

        $patientName = SecurityInputSanitizer::cleanNullableText($validated['patient_name'] ?? null, 200)
            ?: $admission?->patient_name;

        $docBase64 = null;
        $docFilename = null;
        $docMime = null;
        $docPath = null;

        if ($attachPdf !== '') {
            if (!$admission) {
                throw ValidationException::withMessages([
                    'attach_pdf' => 'Select a patient admission record to attach its official PDF.',
                ]);
            }
            $this->authorize('generateDocuments', $admission);

            $pdfType = $attachPdf === 'discharge-summary'
                ? DocumentPackPdfService::TYPE_DISCHARGE_SUMMARY_A4
                : DocumentPackPdfService::TYPE_PACK;

            $meta = $pdfService->resolveDocumentMetadata($pdfType, $admission);
            $bytes = $pdfService->generateWithPlaywright($admission, $pdfType);
            $docBase64 = base64_encode($bytes);
            $docFilename = $meta['fileName'];
            $docMime = 'application/pdf';
        } elseif ($uploadedFile) {
            $ext = strtolower((string) $uploadedFile->getClientOriginalExtension());
            if (in_array($ext, self::BLOCKED_ATTACHMENT_EXTENSIONS, true)) {
                throw ValidationException::withMessages([
                    'attachment' => "File type .{$ext} is not allowed.",
                ]);
            }
            $docFilename = SecurityInputSanitizer::cleanText(basename((string) $uploadedFile->getClientOriginalName()), 255) ?: ('attachment.' . $ext);
            $docMime = strtolower((string) ($uploadedFile->getMimeType() ?: 'application/octet-stream'));
            $docBase64 = base64_encode((string) file_get_contents($uploadedFile->getRealPath()));
            $docPath = $uploadedFile->store('whatsapp_attachments', 'local');
        }

        $result = $bridge->sendMessage(
            $phoneNormalized,
            $cleanMessage,
            $patientName,
            $docBase64,
            $docFilename,
            $docMime
        );

        $fallbackUrl = 'https://web.whatsapp.com/send?phone=' . $phoneNormalized
            . ($cleanMessage !== '' ? '&text=' . rawurlencode($cleanMessage) : '');

        if (empty($result['ok'])) {
            $errorMsg = (string) ($result['error'] ?? 'Could not deliver message via linked WhatsApp.');
            $log = WhatsappMessageLog::create([
                'user_id' => $request->user()?->id,
                'admission_id' => $admission?->id,
                'patient_name' => $patientName,
                'phone_raw' => $phoneRaw,
                'phone_normalized' => $phoneNormalized,
                'category' => $validated['category'],
                'message_text' => $cleanMessage !== '' ? $cleanMessage : ('[Attachment: ' . ($docFilename ?: 'PDF') . ']'),
                'source' => SecurityInputSanitizer::cleanNullableText($validated['source'] ?? 'whatsapp_hub', 60),
                'delivery_mode' => 'bridge',
                'status' => 'failed',
                'attachment_name' => $docFilename,
                'attachment_path' => $docPath,
                'attachment_mime' => $docMime,
                'error_message' => SecurityInputSanitizer::cleanNullableText($errorMsg, 500),
                'launched_at' => now(),
            ]);

            $statusCode = (int) ($result['http_status'] ?? 409);
            if ($statusCode < 400 || $statusCode >= 600) {
                $statusCode = 409;
            }

            return response()->json([
                'ok' => false,
                'message' => $errorMsg,
                'bridge_required' => in_array($statusCode, [409, 503], true),
                'fallback_url' => $fallbackUrl,
                'log' => $this->formatLog($log->loadMissing(['user:id,name', 'admission:id,patient_name,uhid,ip_no'])),
            ], $statusCode);
        }

        $log = WhatsappMessageLog::create([
            'user_id' => $request->user()?->id,
            'admission_id' => $admission?->id,
            'patient_name' => $patientName,
            'phone_raw' => $phoneRaw,
            'phone_normalized' => $phoneNormalized,
            'category' => $validated['category'],
            'message_text' => $cleanMessage !== '' ? $cleanMessage : ('[Attachment: ' . ($docFilename ?: 'PDF') . ']'),
            'source' => SecurityInputSanitizer::cleanNullableText($validated['source'] ?? 'whatsapp_hub', 60),
            'delivery_mode' => 'bridge',
            'status' => 'sent',
            'wa_message_id' => SecurityInputSanitizer::cleanNullableText($result['message_id'] ?? null, 120),
            'attachment_name' => $docFilename,
            'attachment_path' => $docPath,
            'attachment_mime' => $docMime,
            'launched_at' => now(),
        ]);

        AuditService::log(
            'whatsapp.sent_in_app',
            WhatsappMessageLog::class,
            $log->id,
            sprintf(
                'Sent in-app WhatsApp message (%s%s) to %s (+%s)',
                $log->category,
                $docFilename ? ' + ' . $docFilename : '',
                $log->patient_name ?: 'Recipient',
                $phoneNormalized
            )
        );

        return response()->json([
            'ok' => true,
            'sent_via' => 'bridge',
            'log' => $this->formatLog($log->loadMissing(['user:id,name', 'admission:id,patient_name,uhid,ip_no'])),
        ], 201);
    }

    public function logSend(Request $request): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()?->canEditAdmissions(), 403, 'You do not have permission to send WhatsApp messages.');

        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'message_text' => ['required', 'string', 'max:4000'],
            'category' => ['required', Rule::in(WhatsappMessageLog::CATEGORIES)],
            'admission_id' => ['nullable', 'integer', 'exists:admissions,id'],
            'patient_name' => ['nullable', 'string', 'max:200'],
            'source' => ['nullable', 'string', 'max:60'],
        ]);

        $phoneRaw = SecurityInputSanitizer::cleanText($validated['phone'], 40);
        $phoneNormalized = WhatsappMessageLog::normalizeIndianPhone($phoneRaw);

        if ($phoneNormalized === '') {
            throw ValidationException::withMessages([
                'phone' => 'Enter a valid 10-digit mobile number or international WhatsApp number.',
            ]);
        }

        $cleanMessage = SecurityInputSanitizer::cleanMultilineText($validated['message_text'], 4000);
        if ($cleanMessage === '') {
            throw ValidationException::withMessages([
                'message_text' => 'Message content cannot be empty.',
            ]);
        }

        $admission = null;
        if (!empty($validated['admission_id'])) {
            $admission = Admission::findOrFail($validated['admission_id']);
            $this->authorize('view', $admission);
        }

        $patientName = SecurityInputSanitizer::cleanNullableText($validated['patient_name'] ?? null, 200)
            ?: $admission?->patient_name;

        $log = WhatsappMessageLog::create([
            'user_id' => $request->user()?->id,
            'admission_id' => $validated['admission_id'] ?? null,
            'patient_name' => $patientName,
            'phone_raw' => $phoneRaw,
            'phone_normalized' => $phoneNormalized,
            'category' => $validated['category'],
            'message_text' => $cleanMessage,
            'source' => SecurityInputSanitizer::cleanNullableText($validated['source'] ?? 'whatsapp_hub', 60),
            'delivery_mode' => 'web_fallback',
            'status' => 'launched',
            'launched_at' => now(),
        ]);

        AuditService::log(
            'whatsapp.web_launched',
            WhatsappMessageLog::class,
            $log->id,
            sprintf('Launched WhatsApp Web fallback (%s) for %s (+%s)', $log->category, $log->patient_name ?: 'Recipient', $phoneNormalized)
        );

        $whatsappUrl = 'https://web.whatsapp.com/send?phone=' . $phoneNormalized . '&text=' . rawurlencode($cleanMessage);

        if ($request->expectsJson()) {
            return response()->json([
                'log' => $this->formatLog($log->loadMissing(['user:id,name', 'admission:id,patient_name,uhid,ip_no'])),
                'whatsapp_url' => $whatsappUrl,
            ], 201);
        }

        return back()->with('status', 'WhatsApp message recorded in send log.');
    }

    public function broadcastPreview(Request $request, WhatsappBroadcastService $broadcastService): JsonResponse
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'scope' => ['nullable', Rule::in(WhatsappBroadcastService::SCOPES)],
            'workflow' => ['nullable', Rule::in(array_merge(['all'], Admission::WORKFLOWS))],
            'consultant' => ['nullable', 'string', 'max:150'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'custom_numbers' => ['nullable', 'string', 'max:4000'],
            'group_jid' => ['nullable', 'string', 'max:120'],
            'exclude_admins' => ['nullable', 'boolean'],
            'excluded_phones' => ['nullable', 'string', 'max:15000'],
        ]);

        $audience = $broadcastService->resolveAudience($validated);

        return response()->json([
            'ok' => true,
            'total_matched' => $audience['total_matched'],
            'unique_count' => $audience['unique_count'],
            'invalid_skipped' => $audience['invalid_skipped'],
            'duplicates_merged' => $audience['duplicates_merged'],
            'hidden_count' => $audience['hidden_count'] ?? 0,
            'admin_count' => $audience['admin_count'] ?? 0,
            'group_name' => $audience['group_name'] ?? '',
            'error' => $audience['error'] ?? null,
            'sample' => $audience['sample'],
        ]);
    }

    public function broadcastStart(Request $request, WhatsappBroadcastService $broadcastService): JsonResponse
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'scope' => ['required', Rule::in(WhatsappBroadcastService::SCOPES)],
            'workflow' => ['nullable', Rule::in(array_merge(['all'], Admission::WORKFLOWS))],
            'consultant' => ['nullable', 'string', 'max:150'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'custom_numbers' => ['nullable', 'string', 'max:4000'],
            'group_jid' => ['nullable', 'string', 'max:120'],
            'exclude_admins' => ['nullable', 'boolean'],
            'excluded_phones' => ['nullable', 'string', 'max:15000'],
            'message_text' => ['required', 'string', 'max:4000'],
            'delay_ms' => ['nullable', 'integer', 'min:2000', 'max:15000'],
            'scheduled_at' => ['nullable', 'date'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);

        if (!empty($validated['scheduled_at'])) {
            $tz = (string) (config('app.timezone') ?: 'Asia/Kolkata');
            $scheduledCarbon = Carbon::parse((string) $validated['scheduled_at'], $tz);
            if ($scheduledCarbon->lte(Carbon::now($tz))) {
                throw ValidationException::withMessages([
                    'scheduled_at' => 'Scheduled date and time must be in the future.',
                ]);
            }
            $validated['scheduled_at'] = $scheduledCarbon;
        }
        $validated['delay_ms'] = (int) ($validated['delay_ms'] ?? WhatsappBroadcast::DEFAULT_DELAY_MS);

        $cleanMessage = SecurityInputSanitizer::cleanMultilineText($validated['message_text'], 4000);
        if ($cleanMessage === '') {
            throw ValidationException::withMessages([
                'message_text' => 'Greeting message text cannot be empty.',
            ]);
        }

        $uploadedFile = $request->file('attachment');
        if ($uploadedFile) {
            $ext = strtolower((string) $uploadedFile->getClientOriginalExtension());
            if (in_array($ext, self::BLOCKED_ATTACHMENT_EXTENSIONS, true)) {
                throw ValidationException::withMessages([
                    'attachment' => "File type .{$ext} is not allowed.",
                ]);
            }
        }

        $audience = $broadcastService->resolveAudience($validated);
        if ($audience['unique_count'] === 0) {
            $errMsg = match ($validated['scope']) {
                'whatsapp_group' => (string) ($audience['error'] ?? 'No sendable members selected from the chosen WhatsApp group.'),
                'custom_numbers' => 'Enter at least one valid 10-digit or international WhatsApp number for the test group.',
                'clinical_staff' => 'No active clinical staff members with valid WhatsApp mobile numbers were found.',
                'other_staff' => 'No active non-clinical (other) staff members with valid WhatsApp mobile numbers were found.',
                'all_staff' => 'No active staff members with valid WhatsApp mobile numbers were found.',
                default => 'No patients with valid WhatsApp mobile numbers match the selected filters.',
            };
            throw ValidationException::withMessages([
                'scope' => $errMsg,
            ]);
        }

        if (!empty($audience['group_name'])) {
            $validated['group_name'] = (string) $audience['group_name'];
        }

        $validated['message_text'] = $cleanMessage;
        $broadcast = $broadcastService->createCampaign(
            $request->user(),
            $validated,
            $audience['recipients'],
            $uploadedFile
        );

        $audienceLabel = match ($broadcast->scope) {
            'whatsapp_group' => 'WhatsApp group members',
            'custom_numbers' => 'test numbers',
            'clinical_staff' => 'clinical staff',
            'other_staff' => 'other staff',
            'all_staff' => 'hospital staff',
            default => 'unique patients',
        };

        AuditService::log(
            $broadcast->status === WhatsappBroadcast::STATUS_SCHEDULED ? 'whatsapp.broadcast_scheduled' : 'whatsapp.broadcast_started',
            WhatsappBroadcast::class,
            $broadcast->id,
            sprintf(
                '%s WhatsApp message "%s" for %d %s (scope: %s, pace: %.1fs%s)',
                $broadcast->status === WhatsappBroadcast::STATUS_SCHEDULED ? 'Scheduled' : 'Started',
                $broadcast->title,
                $broadcast->total_recipients,
                $audienceLabel,
                $broadcast->scope,
                $broadcast->delay_ms / 1000,
                $broadcast->scheduled_at ? ', at ' . $broadcast->scheduled_at->format('d.m.Y h:i A') : ''
            )
        );

        return response()->json([
            'ok' => true,
            'broadcast' => $broadcastService->formatBroadcast($broadcast),
        ], 201);
    }

    public function broadcastNext(
        Request $request,
        WhatsappBroadcast $broadcast,
        WhatsappBridgeService $bridge,
        WhatsappBroadcastService $broadcastService
    ): JsonResponse {
        $this->ensureAdmin($request);

        $result = $broadcastService->dispatchNextRecipient($broadcast, $bridge);

        $payload = [
            'ok' => $result['ok'],
            'done' => $result['done'] ?? false,
            'remaining' => $result['remaining'] ?? null,
            'bridge_required' => $result['bridge_required'] ?? false,
            'message' => $result['message'] ?? null,
            'broadcast' => $result['broadcast'] ?? $broadcastService->formatBroadcast($broadcast->fresh('user:id,name')),
            'last_recipient' => $result['last_recipient'] ?? null,
            'log' => !empty($result['log']) ? $this->formatLog($result['log']) : null,
        ];

        return response()->json($payload, (int) ($result['http_status'] ?? 200));
    }

    public function broadcastPause(
        Request $request,
        WhatsappBroadcast $broadcast,
        WhatsappBroadcastService $broadcastService
    ): JsonResponse {
        $this->ensureAdmin($request);

        if ($broadcast->status === WhatsappBroadcast::STATUS_RUNNING) {
            $broadcast->update(['status' => WhatsappBroadcast::STATUS_PAUSED]);
        }

        return response()->json([
            'ok' => true,
            'broadcast' => $broadcastService->formatBroadcast($broadcast->fresh('user:id,name')),
        ]);
    }

    public function broadcastResume(
        Request $request,
        WhatsappBroadcast $broadcast,
        WhatsappBroadcastService $broadcastService
    ): JsonResponse {
        $this->ensureAdmin($request);

        if ($broadcast->status === WhatsappBroadcast::STATUS_PAUSED) {
            $broadcast->recipients()
                ->where('status', 'processing')
                ->update(['status' => WhatsappBroadcastRecipient::STATUS_PENDING]);

            $broadcast->update([
                'status' => WhatsappBroadcast::STATUS_RUNNING,
                'last_error' => null,
            ]);
        }

        return response()->json([
            'ok' => true,
            'broadcast' => $broadcastService->formatBroadcast($broadcast->fresh('user:id,name')),
        ]);
    }

    public function broadcastCancel(
        Request $request,
        WhatsappBroadcast $broadcast,
        WhatsappBroadcastService $broadcastService
    ): JsonResponse {
        $this->ensureAdmin($request);

        if (in_array($broadcast->status, [WhatsappBroadcast::STATUS_SCHEDULED, WhatsappBroadcast::STATUS_RUNNING, WhatsappBroadcast::STATUS_PAUSED], true)) {
            $skipped = $broadcast->recipients()
                ->whereIn('status', [WhatsappBroadcastRecipient::STATUS_PENDING, 'processing'])
                ->update(['status' => WhatsappBroadcastRecipient::STATUS_SKIPPED]);

            $broadcast->update([
                'status' => WhatsappBroadcast::STATUS_CANCELLED,
                'skipped_count' => $broadcast->skipped_count + $skipped,
                'completed_at' => now(),
            ]);

            AuditService::log(
                'whatsapp.broadcast_cancelled',
                WhatsappBroadcast::class,
                $broadcast->id,
                sprintf('Stopped bulk greeting "%s" (%d sent, %d skipped)', $broadcast->title, $broadcast->sent_count, $broadcast->skipped_count)
            );
        }

        return response()->json([
            'ok' => true,
            'broadcast' => $broadcastService->formatBroadcast($broadcast->fresh('user:id,name')),
        ]);
    }

    public function broadcastSendNow(
        Request $request,
        WhatsappBroadcast $broadcast,
        WhatsappBroadcastService $broadcastService
    ): JsonResponse {
        $this->ensureAdmin($request);

        WhatsappBroadcast::query()
            ->whereKey($broadcast->id)
            ->where('status', WhatsappBroadcast::STATUS_SCHEDULED)
            ->update([
                'status' => WhatsappBroadcast::STATUS_RUNNING,
                'started_at' => now(),
            ]);

        return response()->json([
            'ok' => true,
            'broadcast' => $broadcastService->formatBroadcast($broadcast->fresh('user:id,name')),
        ]);
    }

    public function updateReminderSettings(
        Request $request,
        WhatsappAutoReminderService $reminderService
    ): JsonResponse {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'send_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'send_review' => ['required', 'boolean'],
            'send_suture_removal' => ['required', 'boolean'],
            'send_stent_removal' => ['required', 'boolean'],
            'delay_ms' => ['required', 'integer', 'min:2000', 'max:15000'],
        ]);

        $setting = WhatsappReminderSetting::current();
        $setting->update($validated);

        AuditService::log(
            'whatsapp.reminder_settings_updated',
            WhatsappReminderSetting::class,
            $setting->id,
            sprintf(
                'Updated day-prior auto-reminders (enabled: %s, time: %s, pace: %.1fs)',
                $setting->enabled ? 'yes' : 'no',
                $setting->send_time,
                $setting->delay_ms / 1000
            )
        );

        $tz = $setting->timezone ?: (config('app.timezone') ?: 'Asia/Kolkata');
        $tomorrowIso = Carbon::now($tz)->addDay()->toDateString();
        $preview = $reminderService->previewForDate($tomorrowIso, $setting);
        unset($preview['items']);

        return response()->json([
            'ok' => true,
            'settings' => $setting->fresh()->toFrontendArray(),
            'preview' => $preview,
        ]);
    }

    public function runRemindersNow(
        Request $request,
        WhatsappAutoReminderService $reminderService,
        WhatsappBridgeService $bridge
    ): JsonResponse {
        $this->ensureAdmin($request);
        @set_time_limit(300);

        $setting = WhatsappReminderSetting::current();
        $tz = $setting->timezone ?: (config('app.timezone') ?: 'Asia/Kolkata');
        $tomorrowIso = Carbon::now($tz)->addDay()->toDateString();

        $result = $reminderService->dispatchRemindersForDate(
            $tomorrowIso,
            $bridge,
            $request->user(),
            false,
            !app()->runningUnitTests()
        );

        $preview = $reminderService->previewForDate($tomorrowIso, $setting->fresh());
        unset($preview['items']);

        return response()->json([
            'ok' => $result['ok'],
            'bridge_required' => $result['bridge_required'] ?? false,
            'summary' => $result['summary'],
            'sent' => $result['sent'],
            'failed' => $result['failed'],
            'settings' => $setting->fresh()->toFrontendArray(),
            'preview' => $preview,
        ], !empty($result['bridge_required']) ? 409 : 200);
    }

    public function downloadLogAttachment(Request $request, WhatsappMessageLog $log): HttpResponse
    {
        $cleanPath = ltrim(str_replace('\\', '/', (string) $log->attachment_path), '/');
        if (str_starts_with($cleanPath, 'whatsapp_broadcasts/')) {
            $this->ensureAdmin($request);
        } elseif ($log->admission_id) {
            $admission = Admission::findOrFail($log->admission_id);
            $this->authorize('view', $admission);
        }

        return $this->streamStoredAttachment(
            $log->attachment_path,
            $log->attachment_name,
            $log->attachment_mime
        );
    }

    public function downloadBroadcastAttachment(Request $request, WhatsappBroadcast $broadcast): HttpResponse
    {
        $this->ensureAdmin($request);

        return $this->streamStoredAttachment(
            $broadcast->attachment_path,
            $broadcast->attachment_name,
            $broadcast->attachment_mime
        );
    }

    private function streamStoredAttachment(?string $path, ?string $filename, ?string $mime): HttpResponse
    {
        $cleanPath = ltrim(str_replace('\\', '/', (string) $path), '/');
        $allowedPrefix = str_starts_with($cleanPath, 'whatsapp_attachments/')
            || str_starts_with($cleanPath, 'whatsapp_broadcasts/');

        if ($cleanPath === '' || !$allowedPrefix || str_contains($cleanPath, '..') || !Storage::disk('local')->exists($cleanPath)) {
            abort(404, 'Attachment file is not available.');
        }

        $safeMime = strtolower(trim((string) $mime));
        if ($safeMime === 'image/jpg') {
            $safeMime = 'image/jpeg';
        }
        if ($safeMime === '') {
            $safeMime = 'application/octet-stream';
        }

        $inlineAllowed = in_array($safeMime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true);
        $safeName = str_replace(['"', "\r", "\n", '\\', '/'], '_', (string) ($filename ?: basename($cleanPath)));
        $disposition = ($inlineAllowed ? 'inline' : 'attachment') . '; filename="' . $safeName . '"';

        return response(Storage::disk('local')->get($cleanPath), 200, [
            'Content-Type' => $safeMime,
            'Content-Disposition' => $disposition,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function ensureAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->isAdmin(),
            403,
            'Only administrators can send bulk greetings to patients.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function formatLog(WhatsappMessageLog $log): array
    {
        $hasFile = false;
        if (!empty($log->attachment_path)) {
            $path = (string) $log->attachment_path;
            if (!array_key_exists($path, $this->attachmentExistsCache)) {
                $this->attachmentExistsCache[$path] = Storage::disk('local')->exists($path);
            }
            $hasFile = $this->attachmentExistsCache[$path];
        }

        return [
            'id' => $log->id,
            'admission_id' => $log->admission_id,
            'patient_name' => $log->patient_name ?: ($log->admission?->patient_name ?? 'Recipient'),
            'uhid' => $log->admission?->uhid,
            'ip_no' => $log->admission?->ip_no,
            'phone_raw' => $log->phone_raw,
            'phone_normalized' => $log->phone_normalized,
            'category' => $log->category,
            'message_text' => $log->message_text,
            'source' => $log->source,
            'delivery_mode' => $log->delivery_mode ?: 'bridge',
            'status' => $log->status ?: 'sent',
            'attachment_name' => $log->attachment_name,
            'attachment_mime' => $log->attachment_mime,
            'attachment_is_image' => $log->isImageAttachment(),
            'attachment_url' => $hasFile
                ? route('whatsapp.logs.attachment', ['log' => $log->id], false)
                : null,
            'error_message' => $log->error_message,
            'sender_name' => $log->user?->name ?? 'Staff',
            'launched_at' => ($log->launched_at ?? $log->created_at)?->toIso8601String(),
        ];
    }
}
