<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;

class DatabaseBackupCommand extends Command
{
    protected $signature = 'db:backup
        {--local-only : Save password-protected backup locally without emailing it}
        {--prune-only : Only apply local retention cleanup without creating a new dump}
        {--trigger=cli : Execution source (cli, scheduled, manual)}';

    protected $description = 'Create an AES-256 password-protected database backup archive and send it by email.';

    public function handle(DatabaseBackupService $backupService): int
    {
        if ($this->option('prune-only')) {
            $res = $backupService->pruneOldBackups();
            $this->info("Pruned {$res['local_pruned']} local backup archive(s).");
            return self::SUCCESS;
        }

        $trigger = (string) ($this->option('trigger') ?: 'cli');
        $localOnly = (bool) $this->option('local-only');

        $backup = $backupService->runBackup($trigger, null, $localOnly);

        if ($backup->status === 'failed') {
            $this->error("Database backup failed: {$backup->error_message}");
            return self::FAILURE;
        }

        $this->info(sprintf(
            'Protected database backup %s completed [%s] (%s).',
            $backup->file_name,
            $backup->status,
            $backup->humanFileSize()
        ));

        return self::SUCCESS;
    }
}
