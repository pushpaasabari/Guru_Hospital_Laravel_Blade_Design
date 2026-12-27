<?php

namespace App\Services;

use App\Models\User;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappReminderDispatch;
use App\Models\WhatsappReminderSetting;
use App\Support\SecurityInputSanitizer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class WhatsappAutoReminderService
{
    public function __construct(
        protected FollowUpScheduleService $scheduleService
    ) {}

    /**
     * Build the preview list of day-prior WhatsApp reminders due for a given scheduled date.
     *
     * @return array<string, mixed>
     */
    public function previewForDate(string $targetDateIso, ?WhatsappReminderSetting $setting = null): array
    {
        $setting = $setting ?: WhatsappReminderSetting::current();
        $daily = $this->scheduleService->buildDailyScheduleData(['date' => $targetDateIso]);

        $enabledTypes = [];
        if ($setting->send_review) {
            $enabledTypes[] = FollowUpScheduleService::TYPE_REVIEW;
        }
        if ($setting->send_suture_removal) {
            $enabledTypes[] = FollowUpScheduleService::TYPE_SUTURE_REMOVAL;
        }
        if ($setting->send_stent_removal) {
            $enabledTypes[] = FollowUpScheduleService::TYPE_STENT_REMOVAL;
        }

        $alreadySentKeys = WhatsappReminderDispatch::query()
            ->whereDate('scheduled_date', $daily['date'])
            ->where('status', WhatsappReminderDispatch::STATUS_SENT)
            ->get(['admission_id', 'reminder_type'])
            ->mapWithKeys(fn (WhatsappReminderDispatch $d) => ["{$d->admission_id}:{$d->reminder_type}" => true])
            ->all();

        $pending = [];
        $alreadySentCount = 0;
        $invalidPhoneCount = 0;
        $countsByType = [
            FollowUpScheduleService::TYPE_REVIEW => 0,
            FollowUpScheduleService::TYPE_SUTURE_REMOVAL => 0,
            FollowUpScheduleService::TYPE_STENT_REMOVAL => 0,
        ];

        foreach ($daily['events'] as $ev) {
            $type = (string) ($ev['type'] ?? '');
            if (!in_array($type, $enabledTypes, true)) {
                continue;
            }

            $admissionId = (int) ($ev['admission_id'] ?? 0);
            if ($admissionId <= 0) {
                continue;
            }

            $key = "{$admissionId}:{$type}";
            if (isset($alreadySentKeys[$key])) {
                $alreadySentCount++;
                continue;
            }

            $phoneRaw = trim((string) ($ev['contact'] ?? ''));
            $phoneNormalized = WhatsappMessageLog::normalizeIndianPhone($phoneRaw);
            if ($phoneNormalized === '') {
                $invalidPhoneCount++;
                continue;
            }

            $countsByType[$type] = ($countsByType[$type] ?? 0) + 1;
            $pending[] = [
                'admission_id' => $admissionId,
                'type' => $type,
                'type_label' => (string) ($ev['type_label'] ?? FollowUpScheduleService::TYPE_LABELS[$type] ?? 'Follow-Up'),
                'scheduled_date' => (string) $daily['date'],
                'scheduled_date_display' => (string) ($ev['scheduled_date_display'] ?? $daily['dateDisplay']),
                'patient_name' => (string) ($ev['patient_name'] ?? 'Patient'),
                'uhid' => (string) ($ev['uhid'] ?? ''),
                'ip_no' => (string) ($ev['ip_no'] ?? ''),
                'doctor_name' => (string) ($ev['doctor_name'] ?? ''),
                'procedure_done' => (string) ($ev['procedure_done'] ?? ''),
                'follow_up' => (string) ($ev['follow_up'] ?? ''),
                'phone_raw' => $phoneRaw,
                'phone_normalized' => $phoneNormalized,
                'message_text' => $this->buildReminderMessage($ev),
            ];
        }

        return [
            'target_date' => $daily['date'],
            'target_date_display' => $daily['dateDisplay'],
            'target_date_label' => $daily['dateLabel'],
            'pending_count' => count($pending),
            'already_sent_count' => $alreadySentCount,
            'invalid_phone_count' => $invalidPhoneCount,
            'counts_by_type' => $countsByType,
            'items' => $pending,
            'sample' => array_slice($pending, 0, 20),
        ];
    }

    /**
     * Format Guru Hospital's day-prior WhatsApp reminder message for Review, Suture Removal, or Stent Removal.
     *
     * @param  array<string, mixed>  $ev
     */
    public function buildReminderMessage(array $ev): string
    {
        $type = (string) ($ev['type'] ?? '');
        $typeLabel = (string) ($ev['type_label'] ?? FollowUpScheduleService::TYPE_LABELS[$type] ?? 'Follow-Up Review');
        $dateDisplay = (string) ($ev['scheduled_date_display'] ?? 'tomorrow');

        $lines = [
            '*GURU HOSPITAL — FOLLOW-UP REMINDER*',
            '',
            'Dear *' . trim((string) ($ev['patient_name'] ?? 'Patient')) . '*,',
        ];

        $ids = array_filter([
            !empty($ev['uhid']) ? 'UHID: ' . trim((string) $ev['uhid']) : null,
            !empty($ev['ip_no']) ? 'IP No: ' . trim((string) $ev['ip_no']) : null,
        ]);
        if (!empty($ids)) {
            $lines[] = implode(' | ', $ids);
        }

        $lines[] = '';
        $lines[] = "This is a reminder for your scheduled *{$typeLabel}* tomorrow on *{$dateDisplay}*.";

        if (!empty($ev['doctor_name'])) {
            $lines[] = '*Consultant:* ' . trim((string) $ev['doctor_name']);
        }
        if (!empty($ev['procedure_done'])) {
            $lines[] = '*Procedure:* ' . trim((string) $ev['procedure_done']);
        }
        if (!empty($ev['follow_up'])) {
            $lines[] = '*Instructions:* ' . trim((string) $ev['follow_up']);
        }

        if ($type === FollowUpScheduleService::TYPE_STENT_REMOVAL) {
            $lines[] = '';
            $lines[] = "வயிற்றுக்குள் வைக்கப்பட்டிருக்கும் ஸ்டெண்ட் என்ற டியூபை எடுப்பதற்கு *{$dateDisplay}* அன்று வர வேண்டும். ஒரு நாள் முன்னர் மருத்துவமனையை தொடர்பு கொண்டு நேரம் அறிந்து கொள்ள வேண்டும்.";
        }

        $lines[] = '';
        $lines[] = 'Kindly bring your Discharge Summary when visiting the hospital.';
        $lines[] = 'For confirmation, contact reception: 04342-262266, 7418084266';
        $lines[] = 'Thank you — *Guru Hospital*';

        return implode("\n", $lines);
    }

    /**
     * Dispatch all pending reminders for the specified scheduled date with anti-ban pacing.
     *
     * @return array<string, mixed>
     */
    public function dispatchRemindersForDate(
        string $targetDateIso,
        WhatsappBridgeService $bridge,
        ?User $actor = null,
        bool $markDailyRun = false,
        bool $sleepBetween = true
    ): array {
        $setting = WhatsappReminderSetting::current();
        $preview = $this->previewForDate($targetDateIso, $setting);
        $tz = $setting->timezone ?: (config('app.timezone') ?: 'Asia/Kolkata');
        $todayIso = Carbon::now($tz)->toDateString();

        $sent = 0;
        $failed = 0;
        $bridgeOffline = false;
        $lastError = null;
        $delayMs = max(2000, min(15000, (int) ($setting->delay_ms ?: WhatsappReminderSetting::DEFAULT_DELAY_MS)));

        $items = $preview['items'];
        $total = count($items);

        foreach ($items as $index => $item) {
            $sendResult = $bridge->sendMessage(
                $item['phone_normalized'],
                $item['message_text'],
                $item['patient_name']
            );

            $httpStatus = (int) ($sendResult['http_status'] ?? 500);
            if (empty($sendResult['ok']) && in_array($httpStatus, [409, 503], true)) {
                $bridgeOffline = true;
                $lastError = SecurityInputSanitizer::cleanNullableText(
                    (string) ($sendResult['error'] ?? 'WhatsApp QR bridge is offline or unlinked.'),
                    500
                );
                break;
            }

            $ok = !empty($sendResult['ok']);
            $errMsg = $ok
                ? null
                : SecurityInputSanitizer::cleanNullableText((string) ($sendResult['error'] ?? 'Delivery failed.'), 500);
            $waId = $ok
                ? SecurityInputSanitizer::cleanNullableText($sendResult['message_id'] ?? null, 120)
                : null;

            WhatsappReminderDispatch::updateOrCreate(
                [
                    'admission_id' => $item['admission_id'],
                    'reminder_type' => $item['type'],
                    'scheduled_date' => $item['scheduled_date'],
                ],
                [
                    'phone_normalized' => $item['phone_normalized'],
                    'status' => $ok ? WhatsappReminderDispatch::STATUS_SENT : WhatsappReminderDispatch::STATUS_FAILED,
                    'wa_message_id' => $waId,
                    'error_message' => $errMsg,
                    'sent_at' => now(),
                ]
            );

            WhatsappMessageLog::create([
                'user_id' => $actor?->id,
                'admission_id' => $item['admission_id'],
                'patient_name' => $item['patient_name'],
                'phone_raw' => $item['phone_raw'],
                'phone_normalized' => $item['phone_normalized'],
                'category' => WhatsappMessageLog::CATEGORY_FOLLOW_UP,
                'message_text' => $item['message_text'],
                'source' => 'auto_reminder',
                'delivery_mode' => 'bridge',
                'status' => $ok ? 'sent' : 'failed',
                'wa_message_id' => $waId,
                'error_message' => $errMsg,
                'launched_at' => now(),
            ]);

            if ($ok) {
                $sent++;
            } else {
                $failed++;
                $lastError = $errMsg;
            }

            if ($sleepBetween && $index < $total - 1) {
                usleep($delayMs * 1000);
            }
        }

        if ($bridgeOffline) {
            $summary = "Paused for {$preview['target_date_display']}: {$sent} sent before WhatsApp QR went offline. Will retry automatically.";
            $setting->update([
                'last_run_at' => now(),
                'last_summary' => SecurityInputSanitizer::cleanText($summary, 500),
            ]);
        } else {
            $summary = sprintf(
                'Reminders for %s: %d sent, %d failed, %d already sent, %d skipped (no valid phone).',
                $preview['target_date_display'],
                $sent,
                $failed,
                $preview['already_sent_count'],
                $preview['invalid_phone_count']
            );

            $updates = [
                'last_run_at' => now(),
                'last_summary' => SecurityInputSanitizer::cleanText($summary, 500),
            ];
            if ($markDailyRun) {
                $updates['last_run_date'] = $todayIso;
            }
            $setting->update($updates);
        }

        if ($sent > 0 || $failed > 0) {
            AuditService::log(
                'whatsapp.auto_reminders_run',
                WhatsappReminderSetting::class,
                $setting->id,
                $summary
            );
        }

        return [
            'ok' => !$bridgeOffline,
            'bridge_required' => $bridgeOffline,
            'target_date' => $preview['target_date'],
            'target_date_display' => $preview['target_date_display'],
            'sent' => $sent,
            'failed' => $failed,
            'already_sent' => $preview['already_sent_count'],
            'invalid_skipped' => $preview['invalid_phone_count'],
            'summary' => $summary,
            'last_error' => $lastError,
        ];
    }

    /**
     * Check whether today's scheduled day-prior reminder run is due and execute it for tomorrow's appointments.
     *
     * @return array<string, mixed>
     */
    public function runDueAutoReminders(WhatsappBridgeService $bridge, bool $sleepBetween = true): array
    {
        $setting = WhatsappReminderSetting::current();
        $tz = $setting->timezone ?: (config('app.timezone') ?: 'Asia/Kolkata');
        $now = Carbon::now($tz);
        $todayIso = $now->toDateString();

        if (!$setting->enabled) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'Auto-reminders are disabled.'];
        }

        if ($setting->last_run_date && $setting->last_run_date->format('Y-m-d') === $todayIso) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'Already ran today.'];
        }

        $sendTime = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $setting->send_time)
            ? (string) $setting->send_time
            : WhatsappReminderSetting::DEFAULT_SEND_TIME;

        if ($now->format('H:i') < $sendTime) {
            return ['ok' => true, 'skipped' => true, 'reason' => "Scheduled for {$sendTime} {$tz}."];
        }

        $lock = Cache::lock('guru:wa_reminders_due_lock', 300);
        if (!$lock->get()) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'Reminder dispatch already running.'];
        }

        try {
            $tomorrowIso = $now->copy()->addDay()->toDateString();

            return $this->dispatchRemindersForDate($tomorrowIso, $bridge, null, true, $sleepBetween);
        } finally {
            $lock->release();
        }
    }
}
