<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\ClinicalStaff;
use App\Models\StaffAttendanceMember;
use App\Models\User;
use App\Models\WhatsappBroadcast;
use App\Models\WhatsappBroadcastRecipient;
use App\Models\WhatsappMessageLog;
use App\Support\SecurityInputSanitizer;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WhatsappBroadcastService
{
    public const SCOPES = [
        'all',
        'current_month',
        'discharged',
        'inpatients',
        'custom_dates',
        'clinical_staff',
        'other_staff',
        'all_staff',
        'whatsapp_group',
        'custom_numbers',
    ];

    public const STAFF_SCOPES = [
        'clinical_staff',
        'other_staff',
        'all_staff',
    ];

    public const MAX_CUSTOM_NUMBERS = 100;

    /** @var array<string, bool> */
    private array $attachmentExistsCache = [];

    /**
     * Resolve deduplicated patient recipients matching the selected broadcast filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function resolveAudience(array $filters): array
    {
        $scope = in_array($filters['scope'] ?? 'all', self::SCOPES, true)
            ? (string) $filters['scope']
            : 'all';

        if ($scope === 'custom_numbers') {
            return $this->resolveCustomNumbersAudience((string) ($filters['custom_numbers'] ?? ''));
        }

        if ($scope === 'whatsapp_group') {
            $excludedRaw = (string) ($filters['excluded_phones'] ?? '');
            $excludedList = [];
            if ($excludedRaw !== '') {
                $decoded = json_decode($excludedRaw, true);
                if (is_array($decoded)) {
                    $excludedList = $decoded;
                } else {
                    $excludedList = preg_split('/[\s,;]+/', $excludedRaw) ?: [];
                }
            }

            return $this->resolveWhatsappGroupAudience(
                trim((string) ($filters['group_jid'] ?? '')),
                filter_var($filters['exclude_admins'] ?? false, FILTER_VALIDATE_BOOLEAN),
                $excludedList
            );
        }

        if (in_array($scope, self::STAFF_SCOPES, true)) {
            return $this->resolveStaffAudience($scope);
        }

        $workflow = trim((string) ($filters['workflow'] ?? 'all'));
        $consultant = trim((string) ($filters['consultant'] ?? ''));
        $fromDate = trim((string) ($filters['from_date'] ?? ''));
        $toDate = trim((string) ($filters['to_date'] ?? ''));

        $tz = config('app.timezone') ?: 'Asia/Kolkata';

        $query = Admission::query()
            ->when($scope === 'current_month', function ($q) use ($tz) {
                $start = Carbon::now($tz)->startOfMonth()->startOfDay();
                $end = Carbon::now($tz)->endOfMonth()->endOfDay();
                $q->whereBetween('admission_at', [$start, $end]);
            })
            ->when($scope === 'discharged', fn ($q) => $q->whereNotNull('discharge_at'))
            ->when($scope === 'inpatients', fn ($q) => $q->whereNull('discharge_at')
                ->where(function ($sub) {
                    $sub->whereNull('format')
                        ->orWhere('format', '!=', Admission::FORMAT_CANCELLED);
                }))
            ->when($scope === 'custom_dates' && ($fromDate !== '' || $toDate !== ''), function ($q) use ($fromDate, $toDate, $tz) {
                if ($fromDate !== '') {
                    $q->where('admission_at', '>=', Carbon::parse($fromDate, $tz)->startOfDay());
                }
                if ($toDate !== '') {
                    $q->where('admission_at', '<=', Carbon::parse($toDate, $tz)->endOfDay());
                }
            })
            ->when($workflow !== '' && $workflow !== 'all', fn ($q) => $q->where('surgery_type', $workflow))
            ->when($consultant !== '', fn ($q) => $q->where('consultant', $consultant))
            ->orderByDesc('id');

        $admissions = $query->get([
            'id',
            'patient_name',
            'uhid',
            'ip_no',
            'contact',
            'consultant',
            'diagnosis',
            'procedure_done',
            'procedure_name',
            'follow_up',
            'surgery_type',
            'admission_at',
            'discharge_at',
        ]);

        $uniqueRecipients = [];
        $seenPhones = [];
        $invalidSkipped = 0;
        $duplicatesMerged = 0;

        foreach ($admissions as $adm) {
            $phoneRaw = trim((string) $adm->contact);
            $phoneNormalized = WhatsappMessageLog::normalizeIndianPhone($phoneRaw);

            if ($phoneNormalized === '') {
                $invalidSkipped++;
                continue;
            }

            if (isset($seenPhones[$phoneNormalized])) {
                $duplicatesMerged++;
                continue;
            }

            $seenPhones[$phoneNormalized] = true;
            $uniqueRecipients[] = [
                'admission_id' => $adm->id,
                'patient_name' => $adm->patient_name ?: 'Patient',
                'uhid' => $adm->uhid ?: '',
                'ip_no' => $adm->ip_no ?: '',
                'consultant' => $adm->consultant ?: '',
                'diagnosis' => $adm->diagnosis ?: '',
                'procedure' => $adm->procedure_done ?: ($adm->procedure_name ?: ''),
                'follow_up' => $adm->follow_up ?: '',
                'phone_raw' => $phoneRaw,
                'phone_normalized' => $phoneNormalized,
            ];
        }

        return [
            'scope' => $scope,
            'workflow' => $workflow ?: 'all',
            'consultant' => $consultant,
            'total_matched' => $admissions->count(),
            'unique_count' => count($uniqueRecipients),
            'invalid_skipped' => $invalidSkipped,
            'duplicates_merged' => $duplicatesMerged,
            'recipients' => $uniqueRecipients,
            'sample' => array_slice($uniqueRecipients, 0, 15),
        ];
    }

    /**
     * Parse, normalize, and deduplicate a custom test number group (never queries patient admissions).
     *
     * Supports plain numbers or labeled entries separated by newlines, commas, or semicolons:
     * e.g. "9876543210", "Sabari: 9443322110", "+91 91234 56789 - Test Staff"
     *
     * @return array<string, mixed>
     */
    public function resolveCustomNumbersAudience(string $rawInput): array
    {
        $entries = preg_split('/[\r\n,;]+/', $rawInput) ?: [];
        $uniqueRecipients = [];
        $seenPhones = [];
        $totalMatched = 0;
        $invalidSkipped = 0;
        $duplicatesMerged = 0;

        foreach ($entries as $entry) {
            $trimmed = trim((string) $entry);
            if ($trimmed === '') {
                continue;
            }

            $totalMatched++;
            $label = '';
            $phoneCandidate = $trimmed;

            if (preg_match('/^(.+?)(?::|\s+-\s+|\t)(.+)$/', $trimmed, $m)) {
                $left = trim($m[1]);
                $right = trim($m[2]);
                $leftNorm = WhatsappMessageLog::normalizeIndianPhone($left);
                $rightNorm = WhatsappMessageLog::normalizeIndianPhone($right);

                if ($rightNorm !== '' && $leftNorm === '') {
                    $label = $left;
                    $phoneCandidate = $right;
                } elseif ($leftNorm !== '' && $rightNorm === '') {
                    $label = $right;
                    $phoneCandidate = $left;
                }
            }

            $phoneNormalized = WhatsappMessageLog::normalizeIndianPhone($phoneCandidate);
            if ($phoneNormalized === '') {
                $invalidSkipped++;
                continue;
            }

            if (isset($seenPhones[$phoneNormalized])) {
                $duplicatesMerged++;
                continue;
            }

            if (count($uniqueRecipients) >= self::MAX_CUSTOM_NUMBERS) {
                $invalidSkipped++;
                continue;
            }

            $seenPhones[$phoneNormalized] = true;
            $cleanLabel = $label !== ''
                ? SecurityInputSanitizer::cleanText($label, 120)
                : ('Test Recipient #' . (count($uniqueRecipients) + 1));

            $uniqueRecipients[] = [
                'admission_id' => null,
                'patient_name' => $cleanLabel !== '' ? $cleanLabel : ('Test Recipient #' . (count($uniqueRecipients) + 1)),
                'uhid' => 'TEST',
                'ip_no' => '',
                'consultant' => '',
                'diagnosis' => '',
                'procedure' => '',
                'follow_up' => '',
                'phone_raw' => SecurityInputSanitizer::cleanText($phoneCandidate, 40),
                'phone_normalized' => $phoneNormalized,
            ];
        }

        return [
            'scope' => 'custom_numbers',
            'workflow' => 'all',
            'consultant' => '',
            'total_matched' => $totalMatched,
            'unique_count' => count($uniqueRecipients),
            'invalid_skipped' => $invalidSkipped,
            'duplicates_merged' => $duplicatesMerged,
            'recipients' => $uniqueRecipients,
            'sample' => array_slice($uniqueRecipients, 0, 15),
        ];
    }

    /**
     * Resolve individual sendable members from a joined WhatsApp group via the linked bridge.
     *
     * @param  array<int, mixed>  $excludedPhones
     * @return array<string, mixed>
     */
    public function resolveWhatsappGroupAudience(
        string $groupJid,
        bool $excludeAdmins = false,
        array $excludedPhones = []
    ): array {
        $empty = [
            'scope' => 'whatsapp_group',
            'workflow' => 'all',
            'consultant' => '',
            'group_name' => '',
            'total_matched' => 0,
            'unique_count' => 0,
            'invalid_skipped' => 0,
            'duplicates_merged' => 0,
            'hidden_count' => 0,
            'admin_count' => 0,
            'recipients' => [],
            'sample' => [],
            'error' => null,
        ];

        if ($groupJid === '' || !str_ends_with($groupJid, '@g.us')) {
            $empty['error'] = 'Select a joined WhatsApp group first.';
            return $empty;
        }

        $res = app(WhatsappBridgeService::class)->listGroups();
        if (empty($res['ok']) || !is_array($res['groups'] ?? null)) {
            $empty['error'] = (string) ($res['error'] ?? 'Could not load WhatsApp groups from bridge.');
            return $empty;
        }

        $group = null;
        foreach ($res['groups'] as $candidate) {
            if (($candidate['id'] ?? '') === $groupJid) {
                $group = $candidate;
                break;
            }
        }

        if (!$group) {
            $empty['error'] = 'Selected WhatsApp group was not found on the connected device.';
            return $empty;
        }

        $excludedSet = [];
        foreach ($excludedPhones as $rawPhone) {
            $norm = WhatsappMessageLog::normalizeIndianPhone((string) $rawPhone);
            if ($norm !== '') {
                $excludedSet[$norm] = true;
            }
        }

        $groupName = SecurityInputSanitizer::cleanText((string) ($group['subject'] ?? $groupJid), 120);
        $hiddenCount = (int) ($group['hidden_count'] ?? 0);
        $duplicatesMerged = (int) ($group['duplicates_merged'] ?? 0);
        $adminCount = (int) ($group['admin_count'] ?? 0);
        $members = is_array($group['members'] ?? null) ? $group['members'] : [];

        $uniqueRecipients = [];
        $seenPhones = [];
        $invalidSkipped = $hiddenCount;

        foreach ($members as $member) {
            $phoneNorm = WhatsappMessageLog::normalizeIndianPhone((string) ($member['phone'] ?? ''));
            if ($phoneNorm === '') {
                $invalidSkipped++;
                continue;
            }
            if ($excludeAdmins && !empty($member['is_admin'])) {
                $invalidSkipped++;
                continue;
            }
            if (isset($excludedSet[$phoneNorm])) {
                continue;
            }
            if (isset($seenPhones[$phoneNorm])) {
                $duplicatesMerged++;
                continue;
            }

            $seenPhones[$phoneNorm] = true;
            $label = SecurityInputSanitizer::cleanText((string) ($member['name'] ?? ''), 120) ?: ('Member +' . $phoneNorm);

            $uniqueRecipients[] = [
                'admission_id' => null,
                'patient_name' => $label,
                'uhid' => 'WA-GROUP',
                'ip_no' => !empty($member['is_admin']) ? 'Admin' : 'Member',
                'consultant' => $groupName,
                'diagnosis' => '',
                'procedure' => '',
                'follow_up' => '',
                'phone_raw' => $phoneNorm,
                'phone_normalized' => $phoneNorm,
            ];
        }

        return [
            'scope' => 'whatsapp_group',
            'workflow' => 'all',
            'consultant' => $groupName,
            'group_name' => $groupName,
            'total_matched' => count($members) + $hiddenCount,
            'unique_count' => count($uniqueRecipients),
            'invalid_skipped' => $invalidSkipped,
            'duplicates_merged' => $duplicatesMerged,
            'hidden_count' => $hiddenCount,
            'admin_count' => $adminCount,
            'recipients' => $uniqueRecipients,
            'sample' => array_slice($uniqueRecipients, 0, 15),
            'error' => null,
        ];
    }

    /**
     * Resolve active staff recipients grouped into Clinical Staff, Other Staff, or All Staff.
     * Deduplicates repeat phone numbers across multiple role rows or directories.
     *
     * @return array<string, mixed>
     */
    public function resolveStaffAudience(string $scope): array
    {
        $clinicalRows = ClinicalStaff::query()
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('name')
            ->get(['id', 'name', 'department', 'roles', 'phone']);

        $otherRows = StaffAttendanceMember::query()
            ->where('is_active', true)
            ->whereNull('clinical_staff_id')
            ->orderBy('name')
            ->get(['id', 'name', 'department', 'role_label', 'phone']);

        $clinicalPhones = [];
        foreach ($clinicalRows as $staff) {
            $norm = WhatsappMessageLog::normalizeIndianPhone((string) ($staff->phone ?? ''));
            if ($norm !== '') {
                $clinicalPhones[$norm] = true;
            }
        }

        $candidates = [];

        if ($scope === 'clinical_staff' || $scope === 'all_staff') {
            foreach ($clinicalRows as $staff) {
                $roleList = is_array($staff->roles) ? $staff->roles : [];
                $roleText = implode(', ', array_map(
                    fn ($r) => ucwords(str_replace('_', ' ', (string) $r)),
                    array_filter($roleList, fn ($r) => is_string($r) && trim($r) !== '')
                ));
                $candidates[] = [
                    'name' => trim((string) $staff->name) ?: 'Clinical Staff',
                    'group' => 'CLINICAL STAFF',
                    'role' => $roleText,
                    'department' => trim((string) ($staff->department ?? '')),
                    'phone_raw' => trim((string) ($staff->phone ?? '')),
                    'is_other' => false,
                ];
            }
        }

        if ($scope === 'other_staff' || $scope === 'all_staff') {
            foreach ($otherRows as $member) {
                $candidates[] = [
                    'name' => trim((string) $member->name) ?: 'Staff Member',
                    'group' => 'OTHER STAFF',
                    'role' => trim((string) ($member->role_label ?? '')),
                    'department' => trim((string) ($member->department ?? '')),
                    'phone_raw' => trim((string) ($member->phone ?? '')),
                    'is_other' => true,
                ];
            }
        }

        $uniqueRecipients = [];
        $seenPhones = [];
        $totalMatched = 0;
        $invalidSkipped = 0;
        $duplicatesMerged = 0;

        foreach ($candidates as $row) {
            $phoneNormalized = WhatsappMessageLog::normalizeIndianPhone($row['phone_raw']);

            // Keep anyone listed in the active Clinical Staff directory strictly inside Clinical Staff
            if ($scope === 'other_staff' && $row['is_other'] && $phoneNormalized !== '' && isset($clinicalPhones[$phoneNormalized])) {
                continue;
            }

            $totalMatched++;

            if ($phoneNormalized === '') {
                $invalidSkipped++;
                continue;
            }

            if (isset($seenPhones[$phoneNormalized])) {
                $duplicatesMerged++;
                continue;
            }

            $seenPhones[$phoneNormalized] = true;
            $uniqueRecipients[] = [
                'admission_id' => null,
                'patient_name' => $row['name'],
                'uhid' => $row['group'],
                'ip_no' => $row['role'],
                'consultant' => $row['department'],
                'diagnosis' => '',
                'procedure' => $row['role'],
                'follow_up' => '',
                'phone_raw' => $row['phone_raw'],
                'phone_normalized' => $phoneNormalized,
            ];
        }

        return [
            'scope' => $scope,
            'workflow' => 'all',
            'consultant' => '',
            'total_matched' => $totalMatched,
            'unique_count' => count($uniqueRecipients),
            'invalid_skipped' => $invalidSkipped,
            'duplicates_merged' => $duplicatesMerged,
            'recipients' => $uniqueRecipients,
            'sample' => array_slice($uniqueRecipients, 0, 15),
        ];
    }

    /**
     * Render a personalized greeting message for a single patient.
     *
     * @param  array<string, mixed>  $recipient
     */
    public function renderMessageForPatient(string $template, array $recipient): string
    {
        $patientName = trim((string) ($recipient['patient_name'] ?? 'Patient'));
        $uhid = trim((string) ($recipient['uhid'] ?? ''));
        $ipNo = trim((string) ($recipient['ip_no'] ?? ''));
        $doctor = trim((string) ($recipient['consultant'] ?? ''));
        $diagnosis = trim((string) ($recipient['diagnosis'] ?? ''));
        $procedure = trim((string) ($recipient['procedure'] ?? ''));
        $followUp = trim((string) ($recipient['follow_up'] ?? ''));

        $rendered = strtr($template, [
            '{patient_name}' => $patientName !== '' ? $patientName : 'Patient',
            '{uhid}' => $uhid,
            '{ip_no}' => $ipNo,
            '{doctor}' => $doctor,
            '{diagnosis}' => $diagnosis,
            '{procedure}' => $procedure,
            '{follow_up}' => $followUp,
        ]);

        return trim((string) preg_replace('/[^\S\r\n]{2,}/', ' ', $rendered));
    }

    /**
     * Distinct consultants available for broadcast audience filtering.
     *
     * @return array<int, string>
     */
    public function availableConsultants(): array
    {
        return Admission::query()
            ->whereNotNull('consultant')
            ->where('consultant', '!=', '')
            ->distinct()
            ->orderBy('consultant')
            ->pluck('consultant')
            ->map(fn ($v) => trim((string) $v))
            ->filter(fn ($v) => $v !== '')
            ->values()
            ->all();
    }

    /**
     * Create a persisted bulk greeting broadcast and pre-render personalized recipient rows.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $recipients
     */
    public function createCampaign(
        User $actor,
        array $data,
        array $recipients,
        ?UploadedFile $attachment = null
    ): WhatsappBroadcast {
        $attachmentPath = null;
        $attachmentName = null;
        $attachmentMime = null;

        if ($attachment) {
            $ext = strtolower((string) $attachment->getClientOriginalExtension());
            $attachmentName = SecurityInputSanitizer::cleanText(basename((string) $attachment->getClientOriginalName()), 255)
                ?: ('greeting.' . ($ext ?: 'pdf'));
            $attachmentMime = strtolower((string) ($attachment->getMimeType() ?: 'application/octet-stream'));
            $attachmentPath = $attachment->store('whatsapp_broadcasts', 'local');
        }

        return DB::transaction(function () use ($actor, $data, $recipients, $attachmentPath, $attachmentName, $attachmentMime) {
            $now = now();
            $scope = (string) ($data['scope'] ?? 'all');
            $isNonPatientScope = $scope === 'custom_numbers' || $scope === 'whatsapp_group' || in_array($scope, self::STAFF_SCOPES, true);
            $storedFilterConsultant = $scope === 'whatsapp_group'
                ? (SecurityInputSanitizer::cleanNullableText((string) ($data['group_name'] ?? $data['consultant'] ?? ''), 150))
                : (!$isNonPatientScope ? (trim((string) ($data['consultant'] ?? '')) ?: null) : null);
            $scheduledAt = null;
            if (!empty($data['scheduled_at'])) {
                $tz = (string) (config('app.timezone') ?: 'Asia/Kolkata');
                $candidate = $data['scheduled_at'] instanceof Carbon
                    ? $data['scheduled_at']->copy()
                    : Carbon::parse((string) $data['scheduled_at'], $tz);
                if ($candidate->gt($now)) {
                    $scheduledAt = $candidate;
                }
            }
            $isScheduled = $scheduledAt !== null;
            $broadcast = WhatsappBroadcast::create([
                'user_id' => $actor->id,
                'title' => SecurityInputSanitizer::cleanText((string) ($data['title'] ?? 'Patient Greeting'), 120),
                'scope' => $scope,
                'filter_workflow' => !$isNonPatientScope && ($data['workflow'] ?? 'all') !== 'all' ? (string) $data['workflow'] : null,
                'filter_consultant' => $storedFilterConsultant,
                'filter_from_date' => $scope === 'custom_dates' && !empty($data['from_date']) ? $data['from_date'] : null,
                'filter_to_date' => $scope === 'custom_dates' && !empty($data['to_date']) ? $data['to_date'] : null,
                'message_template' => (string) $data['message_text'],
                'attachment_path' => $attachmentPath,
                'attachment_name' => $attachmentName,
                'attachment_mime' => $attachmentMime,
                'delay_ms' => max(2000, min(15000, (int) ($data['delay_ms'] ?? WhatsappBroadcast::DEFAULT_DELAY_MS))),
                'status' => $isScheduled ? WhatsappBroadcast::STATUS_SCHEDULED : WhatsappBroadcast::STATUS_RUNNING,
                'scheduled_at' => $scheduledAt,
                'total_recipients' => count($recipients),
                'sent_count' => 0,
                'failed_count' => 0,
                'skipped_count' => 0,
                'started_at' => $isScheduled ? null : $now,
            ]);

            $rows = [];
            foreach ($recipients as $recipient) {
                $rows[] = [
                    'whatsapp_broadcast_id' => $broadcast->id,
                    'admission_id' => $recipient['admission_id'],
                    'patient_name' => SecurityInputSanitizer::cleanText((string) $recipient['patient_name'], 200),
                    'phone_raw' => SecurityInputSanitizer::cleanText((string) $recipient['phone_raw'], 40),
                    'phone_normalized' => $recipient['phone_normalized'],
                    'rendered_message' => $this->renderMessageForPatient((string) $data['message_text'], $recipient),
                    'status' => WhatsappBroadcastRecipient::STATUS_PENDING,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 150) as $chunk) {
                WhatsappBroadcastRecipient::insert($chunk);
            }

            return $broadcast->fresh('user:id,name');
        });
    }

    /**
     * Dispatch the next single pending recipient safely with anti-ban pause semantics.
     *
     * @return array<string, mixed>
     */
    public function dispatchNextRecipient(WhatsappBroadcast $broadcast, WhatsappBridgeService $bridge): array
    {
        $broadcast->refresh();

        if ($broadcast->status !== WhatsappBroadcast::STATUS_RUNNING) {
            return [
                'ok' => false,
                'http_status' => 409,
                'message' => 'Broadcast is currently ' . $broadcast->status . '.',
                'broadcast' => $this->formatBroadcast($broadcast),
            ];
        }

        $recipient = DB::transaction(function () use ($broadcast) {
            $candidate = $broadcast->recipients()
                ->where('status', WhatsappBroadcastRecipient::STATUS_PENDING)
                ->orderBy('id')
                ->first();

            if (!$candidate) {
                return null;
            }

            $claimed = WhatsappBroadcastRecipient::query()
                ->whereKey($candidate->id)
                ->where('status', WhatsappBroadcastRecipient::STATUS_PENDING)
                ->update(['status' => 'processing']);

            return $claimed === 1 ? $candidate->fresh() : null;
        });

        if (!$recipient) {
            $stillRemaining = $broadcast->recipients()
                ->whereIn('status', [WhatsappBroadcastRecipient::STATUS_PENDING, 'processing'])
                ->count();

            if ($stillRemaining === 0) {
                $broadcast->update([
                    'status' => WhatsappBroadcast::STATUS_COMPLETED,
                    'completed_at' => $broadcast->completed_at ?: now(),
                ]);
            }

            return [
                'ok' => true,
                'http_status' => 200,
                'done' => $stillRemaining === 0,
                'remaining' => $stillRemaining,
                'broadcast' => $this->formatBroadcast($broadcast->fresh('user:id,name')),
            ];
        }

        $docBase64 = null;
        $docFilename = null;
        $docMime = null;

        if ($broadcast->attachment_path && Storage::disk('local')->exists($broadcast->attachment_path)) {
            $docBase64 = base64_encode((string) Storage::disk('local')->get($broadcast->attachment_path));
            $docFilename = $broadcast->attachment_name;
            $docMime = $broadcast->attachment_mime ?: 'application/octet-stream';
        }

        $sendResult = $bridge->sendMessage(
            $recipient->phone_normalized,
            $recipient->rendered_message,
            $recipient->patient_name,
            $docBase64,
            $docFilename,
            $docMime
        );

        $bridgeHttpStatus = (int) ($sendResult['http_status'] ?? 500);

        // If the WhatsApp QR bridge itself went offline or disconnected, pause without marking patient failed
        if (empty($sendResult['ok']) && in_array($bridgeHttpStatus, [409, 503], true)) {
            $errMsg = (string) ($sendResult['error'] ?? 'WhatsApp QR session disconnected. Reconnect QR to resume.');
            $recipient->update([
                'status' => WhatsappBroadcastRecipient::STATUS_PENDING,
            ]);
            $broadcast->update([
                'status' => WhatsappBroadcast::STATUS_PAUSED,
                'last_error' => SecurityInputSanitizer::cleanNullableText($errMsg, 500),
            ]);

            return [
                'ok' => false,
                'http_status' => 409,
                'bridge_required' => true,
                'message' => $errMsg,
                'broadcast' => $this->formatBroadcast($broadcast->fresh('user:id,name')),
            ];
        }

        $sentOk = !empty($sendResult['ok']);
        $errorMsg = $sentOk
            ? null
            : SecurityInputSanitizer::cleanNullableText((string) ($sendResult['error'] ?? 'Failed to deliver message.'), 500);

        $recipient->update([
            'status' => $sentOk ? WhatsappBroadcastRecipient::STATUS_SENT : WhatsappBroadcastRecipient::STATUS_FAILED,
            'wa_message_id' => $sentOk ? SecurityInputSanitizer::cleanNullableText($sendResult['message_id'] ?? null, 120) : null,
            'error_message' => $errorMsg,
            'sent_at' => now(),
        ]);

        $log = WhatsappMessageLog::create([
            'user_id' => $broadcast->user_id,
            'admission_id' => $recipient->admission_id,
            'patient_name' => $recipient->patient_name,
            'phone_raw' => $recipient->phone_raw,
            'phone_normalized' => $recipient->phone_normalized,
            'category' => WhatsappMessageLog::CATEGORY_GREETING,
            'message_text' => $recipient->rendered_message,
            'source' => 'bulk_greetings',
            'delivery_mode' => 'bridge',
            'status' => $sentOk ? 'sent' : 'failed',
            'wa_message_id' => $recipient->wa_message_id,
            'attachment_name' => $docFilename,
            'attachment_path' => $broadcast->attachment_path,
            'attachment_mime' => $broadcast->attachment_mime,
            'error_message' => $errorMsg,
            'launched_at' => now(),
        ]);

        if ($sentOk) {
            $broadcast->increment('sent_count');
        } else {
            $broadcast->increment('failed_count');
        }

        $broadcast->refresh();
        $remaining = $broadcast->recipients()
            ->whereIn('status', [WhatsappBroadcastRecipient::STATUS_PENDING, 'processing'])
            ->count();

        if ($remaining === 0) {
            $broadcast->update([
                'status' => WhatsappBroadcast::STATUS_COMPLETED,
                'completed_at' => now(),
                'last_error' => null,
            ]);
        } elseif ($broadcast->last_error !== null && $sentOk) {
            $broadcast->update(['last_error' => null]);
        }

        return [
            'ok' => true,
            'http_status' => 200,
            'done' => $remaining === 0,
            'remaining' => $remaining,
            'broadcast' => $this->formatBroadcast($broadcast->fresh('user:id,name')),
            'last_recipient' => [
                'id' => $recipient->id,
                'patient_name' => $recipient->patient_name,
                'phone_normalized' => $recipient->phone_normalized,
                'status' => $recipient->status,
                'error_message' => $recipient->error_message,
            ],
            'log' => $log->loadMissing(['user:id,name', 'admission:id,patient_name,uhid,ip_no']),
        ];
    }

    /**
     * Promote and dispatch all scheduled broadcasts whose scheduled_at has arrived.
     *
     * @return array{promoted: int, sent: int, failed: int, paused: int}
     */
    public function processDueScheduledCampaigns(WhatsappBridgeService $bridge, bool $sleepBetween = true): array
    {
        $promoted = 0;
        $sent = 0;
        $failed = 0;
        $paused = 0;

        $due = WhatsappBroadcast::query()
            ->where('status', WhatsappBroadcast::STATUS_SCHEDULED)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get();

        if ($due->isEmpty()) {
            return [
                'promoted' => 0,
                'sent' => 0,
                'failed' => 0,
                'paused' => 0,
            ];
        }

        foreach ($due as $broadcast) {
            $claimed = WhatsappBroadcast::query()
                ->whereKey($broadcast->id)
                ->where('status', WhatsappBroadcast::STATUS_SCHEDULED)
                ->update([
                    'status' => WhatsappBroadcast::STATUS_RUNNING,
                    'started_at' => now(),
                ]);

            if ($claimed !== 1) {
                continue;
            }

            $promoted++;
            $broadcast->refresh();
            $delayMs = max(2000, min(15000, (int) ($broadcast->delay_ms ?: WhatsappBroadcast::DEFAULT_DELAY_MS)));

            while (true) {
                $result = $this->dispatchNextRecipient($broadcast, $bridge);
                if (!empty($result['bridge_required'])) {
                    $paused++;
                    break 2;
                }

                if (!empty($result['last_recipient']['status'])) {
                    if ($result['last_recipient']['status'] === WhatsappBroadcastRecipient::STATUS_SENT) {
                        $sent++;
                    } else {
                        $failed++;
                    }
                }

                if (!empty($result['done']) || empty($result['ok'])) {
                    break;
                }

                if ($sleepBetween) {
                    usleep($delayMs * 1000);
                }
            }
        }

        return [
            'promoted' => $promoted,
            'sent' => $sent,
            'failed' => $failed,
            'paused' => $paused,
        ];
    }

    public function cleanupAttachment(WhatsappBroadcast $broadcast): void
    {
        if ($broadcast->attachment_path && Storage::disk('local')->exists($broadcast->attachment_path)) {
            Storage::disk('local')->delete($broadcast->attachment_path);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function formatBroadcast(WhatsappBroadcast $broadcast): array
    {
        $hasFile = false;
        if (!empty($broadcast->attachment_path)) {
            $path = (string) $broadcast->attachment_path;
            if (!array_key_exists($path, $this->attachmentExistsCache)) {
                $this->attachmentExistsCache[$path] = Storage::disk('local')->exists($path);
            }
            $hasFile = $this->attachmentExistsCache[$path];
        }

        return [
            'id' => $broadcast->id,
            'title' => $broadcast->title,
            'scope' => $broadcast->scope,
            'filter_workflow' => $broadcast->filter_workflow,
            'filter_consultant' => $broadcast->filter_consultant,
            'message_template' => $broadcast->message_template,
            'attachment_name' => $broadcast->attachment_name,
            'attachment_mime' => $broadcast->attachment_mime,
            'attachment_is_image' => $broadcast->isImageAttachment(),
            'attachment_url' => $hasFile
                ? route('whatsapp.broadcasts.attachment', ['broadcast' => $broadcast->id], false)
                : null,
            'delay_ms' => $broadcast->delay_ms,
            'status' => $broadcast->status,
            'scheduled_at' => $broadcast->scheduled_at?->toIso8601String(),
            'is_due' => $broadcast->status === WhatsappBroadcast::STATUS_SCHEDULED
                && $broadcast->scheduled_at !== null
                && $broadcast->scheduled_at->lte(now()),
            'total_recipients' => $broadcast->total_recipients,
            'sent_count' => $broadcast->sent_count,
            'failed_count' => $broadcast->failed_count,
            'skipped_count' => $broadcast->skipped_count,
            'pending_count' => $broadcast->pendingCount(),
            'last_error' => $broadcast->last_error,
            'sender_name' => $broadcast->user?->name ?? 'Administrator',
            'started_at' => $broadcast->started_at?->toIso8601String(),
            'completed_at' => $broadcast->completed_at?->toIso8601String(),
        ];
    }
}
