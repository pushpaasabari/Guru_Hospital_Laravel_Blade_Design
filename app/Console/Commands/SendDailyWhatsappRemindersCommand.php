<?php

namespace App\Console\Commands;

use App\Services\WhatsappAutoReminderService;
use App\Services\WhatsappBridgeService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendDailyWhatsappRemindersCommand extends Command
{
    protected $signature = 'whatsapp:send-reminders {--date= : Scheduled appointment date (YYYY-MM-DD); defaults to tomorrow} {--force : Ignore enabled flag and send-time check}';

    protected $description = 'Send automatic day-prior WhatsApp reminders for Review, Suture Removal, and Stent Removal';

    public function handle(WhatsappAutoReminderService $reminderService, WhatsappBridgeService $bridge): int
    {
        $dateOption = trim((string) ($this->option('date') ?? ''));
        $force = (bool) $this->option('force');

        if ($force || $dateOption !== '') {
            $tz = (string) (config('app.timezone') ?: 'Asia/Kolkata');
            $targetDate = $dateOption !== ''
                ? $dateOption
                : Carbon::now($tz)->addDay()->toDateString();

            $result = $reminderService->dispatchRemindersForDate($targetDate, $bridge, null, false, true);
            $this->info((string) ($result['summary'] ?? 'Completed reminder dispatch.'));

            return !empty($result['ok']) ? self::SUCCESS : self::FAILURE;
        }

        $result = $reminderService->runDueAutoReminders($bridge, true);
        if (!empty($result['skipped'])) {
            $this->line((string) ($result['reason'] ?? 'Skipped.'));
            return self::SUCCESS;
        }

        $this->info((string) ($result['summary'] ?? 'Completed reminder dispatch.'));
        return !empty($result['ok']) ? self::SUCCESS : self::FAILURE;
    }
}
