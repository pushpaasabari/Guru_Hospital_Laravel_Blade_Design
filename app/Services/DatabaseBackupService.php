<?php

namespace App\Services;

use App\Mail\DatabaseBackupMail;
use App\Models\DatabaseBackup;
use App\Models\DatabaseBackupSetting;
use App\Models\EmailSecuritySetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use PDO;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

class DatabaseBackupService
{
    public const CACHE_SCHEDULER_HEARTBEAT = 'guru:backup_scheduler_last_seen_at';
    public const CACHE_WEB_CHECK_THROTTLE = 'guru:backup_web_catchup_checked';
    private const CACHE_DUE_LOCK = 'guru:backup_due_execution_lock';

    public function __construct(
        private readonly EmailOtpService $emailOtpService
    ) {
    }

    /**
     * Record a heartbeat timestamp whenever Laravel's console scheduler ticks.
     */
    public static function recordSchedulerHeartbeat(?Carbon $at = null): void
    {
        try {
            Cache::forever(self::CACHE_SCHEDULER_HEARTBEAT, ($at ?? now())->toIso8601String());
        } catch (\Throwable) {
            // Never fail backup workflow on transient cache issues.
        }
    }

    /**
     * Last recorded ISO-8601 timestamp when `schedule:run` executed our backup catch-up check.
     */
    public static function lastSchedulerHeartbeatAt(): ?string
    {
        try {
            $value = Cache::get(self::CACHE_SCHEDULER_HEARTBEAT);

            return is_string($value) && $value !== '' ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Clear the 5-minute web catch-up throttle after backup settings are updated.
     */
    public function invalidateCatchupCache(): void
    {
        try {
            Cache::forget(self::CACHE_WEB_CHECK_THROTTLE);
        } catch (\Throwable) {
            // Ignore transient cache failures.
        }
    }

    /**
     * Determine the active scheduled cycle start timestamp in the configured backup timezone.
     */
    public function resolveScheduledWindowStart(DatabaseBackupSetting $setting, ?Carbon $now = null): ?Carbon
    {
        $tz = $setting->schedule_timezone ?: 'Asia/Kolkata';
        $time = (string) ($setting->schedule_time ?: '02:00');
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $matches)) {
            $hour = 2;
            $minute = 0;
        } else {
            $hour = (int) $matches[1];
            $minute = (int) $matches[2];
        }

        try {
            $nowTz = $now ? $now->copy()->setTimezone($tz) : now($tz);
            $todaySlot = $nowTz->copy()->setTime($hour, $minute, 0);
        } catch (\Throwable) {
            $nowTz = $now ? $now->copy()->setTimezone('Asia/Kolkata') : now('Asia/Kolkata');
            $todaySlot = $nowTz->copy()->setTime($hour, $minute, 0);
        }

        if ($nowTz->greaterThanOrEqualTo($todaySlot)) {
            return $todaySlot;
        }

        // Before today's backup hour: only catch up yesterday's missed cycle if a prior daily cadence existed.
        if ($setting->last_success_at !== null) {
            $yesterdaySlot = $todaySlot->copy()->subDay();
            $lastSuccessTz = $setting->last_success_at->copy()->setTimezone($todaySlot->getTimezone());
            if ($lastSuccessTz->lessThan($yesterdaySlot)) {
                return $yesterdaySlot;
            }
        }

        return null;
    }

    /**
     * Determine whether an automated backup should run now for the current scheduled cycle.
     */
    public function isScheduledBackupDue(?Carbon $now = null): bool
    {
        if (!Schema::hasTable('database_backup_settings') || !Schema::hasTable('database_backups')) {
            return false;
        }

        $setting = DatabaseBackupSetting::current();
        if (!$setting->enabled) {
            return false;
        }

        $windowStart = $this->resolveScheduledWindowStart($setting, $now);
        if ($windowStart === null) {
            return false;
        }

        $appTz = (string) (config('app.timezone') ?: 'UTC');
        $windowStartApp = $windowStart->copy()->setTimezone($appTz);
        $nowApp = ($now ? $now->copy() : now())->setTimezone($appTz);

        $alreadyCompletedOrRunning = DatabaseBackup::query()
            ->whereIn('status', ['emailed', 'local_only', 'uploaded', 'running'])
            ->where(function ($q) use ($windowStartApp) {
                $q->where('started_at', '>=', $windowStartApp)
                    ->orWhere(function ($fallback) use ($windowStartApp) {
                        $fallback->whereNull('started_at')
                            ->where('created_at', '>=', $windowStartApp);
                    });
            })
            ->whereIn('trigger_type', ['scheduled', 'auto_catchup'])
            ->exists();

        if ($alreadyCompletedOrRunning) {
            return false;
        }

        $recentFailures = DatabaseBackup::query()
            ->whereIn('trigger_type', ['scheduled', 'auto_catchup'])
            ->where('status', 'failed')
            ->where('started_at', '>=', $windowStartApp)
            ->orderByDesc('id')
            ->get(['id', 'started_at']);

        if ($recentFailures->count() >= 2) {
            return false;
        }

        $latestFailure = $recentFailures->first();
        if ($latestFailure && $latestFailure->started_at !== null) {
            $cooldownCutoff = $nowApp->copy()->subMinutes(60);
            if ($latestFailure->started_at->greaterThan($cooldownCutoff)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Execute the overdue automated backup once per scheduled cycle using an atomic cache lock.
     */
    public function runScheduledBackupIfDue(string $triggerType = 'scheduled', ?Carbon $now = null): ?DatabaseBackup
    {
        if (!$this->isScheduledBackupDue($now)) {
            return null;
        }

        $lock = Cache::lock(self::CACHE_DUE_LOCK, 300);
        if (!$lock->get()) {
            return null;
        }

        try {
            if (!$this->isScheduledBackupDue($now)) {
                return null;
            }

            $setting = DatabaseBackupSetting::current();
            $plainPassword = trim((string) ($setting->getBackupPassword() ?? ''));
            if ($plainPassword === '') {
                $notice = 'Automated daily backup skipped: Configure an Archive Protection Password in Database Backups settings.';
                if ($setting->last_error !== $notice) {
                    $setting->update(['last_error' => $notice]);
                }

                return null;
            }

            return $this->runBackup($triggerType, null, false);
        } finally {
            $lock->release();
            $this->invalidateCatchupCache();
        }
    }

    /**
     * Opportunistic post-response backup catch-up for deployments without a 1-minute OS cron.
     */
    public function handleWebRequestCatchup(): void
    {
        try {
            if (Cache::has(self::CACHE_WEB_CHECK_THROTTLE)) {
                return;
            }

            Cache::put(self::CACHE_WEB_CHECK_THROTTLE, now()->toIso8601String(), now()->addMinutes(5));
            $this->runScheduledBackupIfDue('auto_catchup');
        } catch (\Throwable) {
            // Never interrupt user-facing HTTP lifecycle.
        }
    }

    /**
     * Generate a protected (AES-256 ZIP) database backup and optionally deliver it by email.
     *
     * @param  list<string>|null  $overrideRecipients
     */
    public function runBackup(
        string $triggerType = 'manual',
        ?int $triggeredBy = null,
        bool $localOnly = false,
        ?string $overridePassword = null,
        ?array $overrideRecipients = null
    ): DatabaseBackup {
        @set_time_limit(300);

        $startedAt = now();
        $startedMicro = microtime(true);
        $setting = DatabaseBackupSetting::current();
        $emailSetting = EmailSecuritySetting::current();

        $connectionName = (string) config('database.default');
        $connectionConfig = (array) config("database.connections.{$connectionName}", []);
        $driver = (string) ($connectionConfig['driver'] ?? 'mysql');
        $databaseName = $this->resolveDatabaseLabel($driver, $connectionConfig);

        $tz = $setting->schedule_timezone ?: 'Asia/Kolkata';
        $nowTz = now($tz);
        $timestamp = $nowTz->format('Y-m-d_H-i-s');
        $prefix = preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string) config('backup.filename_prefix', 'guru_hospital_db'));
        $baseName = "{$prefix}_{$driver}_{$timestamp}";

        $plainPassword = trim((string) ($overridePassword ?? $setting->getBackupPassword() ?? ''));
        $useGzipFallback = ($triggerType === 'pre_restore' && $plainPassword === '');
        $fileName = $useGzipFallback ? "{$baseName}.sql.gz" : "{$baseName}.zip";

        $backup = DatabaseBackup::create([
            'file_name' => $fileName,
            'archive_format' => $useGzipFallback ? DatabaseBackup::FORMAT_SQL_GZ : DatabaseBackup::FORMAT_ZIP_AES256,
            'is_password_protected' => !$useGzipFallback,
            'disk_path' => null,
            'database_driver' => $driver,
            'database_name' => $databaseName,
            'status' => 'running',
            'trigger_type' => $triggerType,
            'triggered_by' => $triggeredBy,
            'started_at' => $startedAt,
        ]);

        $tempSqlPath = null;

        try {
            if (!$useGzipFallback && $plainPassword === '') {
                throw new RuntimeException(
                    'Backup Archive Protection Password is not set. Configure a Backup Encryption Password in Database Backups settings first.'
                );
            }

            $dir = (string) config('backup.local_directory', storage_path('app/private/backups'));
            File::ensureDirectoryExists($dir, 0750);
            $localPath = rtrim($dir, DIRECTORY_SEPARATOR.'/').DIRECTORY_SEPARATOR.$fileName;

            $tempSqlPath = rtrim($dir, DIRECTORY_SEPARATOR.'/').DIRECTORY_SEPARATOR.'.tmp_'.$baseName.'_'.bin2hex(random_bytes(6)).'.sql';
            $this->writeSqlDump($connectionName, $driver, $connectionConfig, $tempSqlPath);
            @chmod($tempSqlPath, 0600);

            if ($useGzipFallback) {
                $this->compressSqlFileToGzip($tempSqlPath, $localPath);
            } else {
                $this->packageProtectedZip($tempSqlPath, $localPath, "{$baseName}.sql", $plainPassword);
            }

            $fileSize = is_file($localPath) ? (int) filesize($localPath) : 0;
            $checksum = is_file($localPath) ? (string) hash_file('sha256', $localPath) : null;

            $backup->update([
                'disk_path' => $fileName,
                'file_size_bytes' => $fileSize,
                'sha256_checksum' => $checksum,
            ]);

            $shouldEmail = !$localOnly && ($setting->email_delivery_enabled || $overrideRecipients !== null);
            $recipients = $overrideRecipients !== null
                ? $this->normalizeRecipientList($overrideRecipients)
                : $setting->parsedEmailRecipients();

            if ($shouldEmail && count($recipients) > 0 && $emailSetting->hasCompleteSmtpCredentials()) {
                $this->deliverEmailAttachment(
                    $backup,
                    $localPath,
                    $recipients,
                    $emailSetting,
                    $setting->password_hint ?: null,
                    (bool) $setting->include_checksum_in_email,
                    $nowTz->format('d.m.Y h:i A')
                );

                $backup->update([
                    'status' => 'emailed',
                    'emailed_to' => implode(', ', $recipients),
                    'emailed_at' => now(),
                    'completed_at' => now(),
                    'duration_ms' => (int) round((microtime(true) - $startedMicro) * 1000),
                    'error_message' => null,
                ]);

                $setting->update([
                    'last_run_at' => now(),
                    'last_success_at' => now(),
                    'last_error' => null,
                ]);
            } else {
                $notice = null;
                if (!$localOnly) {
                    if (!$setting->email_delivery_enabled && $overrideRecipients === null) {
                        $notice = 'Automatic email delivery is disabled in settings; saved protected archive locally only.';
                    } elseif (count($recipients) === 0) {
                        $notice = 'No recipient email addresses configured; saved protected archive locally only.';
                    } elseif (!$emailSetting->hasCompleteSmtpCredentials()) {
                        $notice = 'SMTP credentials are incomplete in Email & Password Settings; saved protected archive locally only.';
                    }
                }

                $backup->update([
                    'status' => 'local_only',
                    'completed_at' => now(),
                    'duration_ms' => (int) round((microtime(true) - $startedMicro) * 1000),
                    'error_message' => $notice,
                ]);

                $setting->update([
                    'last_run_at' => now(),
                    'last_success_at' => now(),
                    'last_error' => $notice,
                ]);
            }

            if ($triggerType !== 'pre_restore') {
                $this->pruneOldBackups($setting);
            }

            AuditService::log(
                'backup.completed',
                'DatabaseBackup',
                $backup->id,
                "Protected database backup {$fileName} ({$backup->status}) via {$triggerType}"
            );

            return $backup->fresh();
        } catch (\Throwable $e) {
            $backup->update([
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 2000),
                'completed_at' => now(),
                'duration_ms' => (int) round((microtime(true) - $startedMicro) * 1000),
            ]);

            $setting->update([
                'last_run_at' => now(),
                'last_error' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            AuditService::log(
                'backup.failed',
                'DatabaseBackup',
                $backup->id,
                "Database backup failed ({$triggerType}): ".$e->getMessage()
            );

            return $backup->fresh();
        } finally {
            if ($tempSqlPath && is_file($tempSqlPath)) {
                @unlink($tempSqlPath);
            }
        }
    }

    /**
     * Deliver an existing password-protected local backup archive by email.
     *
     * @param  list<string>|null  $overrideRecipients
     */
    public function sendExistingBackupToEmail(
        DatabaseBackup $backup,
        ?array $overrideRecipients = null,
        ?int $sentBy = null
    ): DatabaseBackup {
        if (!$backup->localFileExists()) {
            throw new RuntimeException('Local backup archive does not exist on disk and cannot be emailed.');
        }

        if (!$backup->is_password_protected) {
            throw new RuntimeException('Only AES-256 password-protected ZIP backups can be sent by email.');
        }

        $setting = DatabaseBackupSetting::current();
        $emailSetting = EmailSecuritySetting::current();

        $recipients = $overrideRecipients !== null
            ? $this->normalizeRecipientList($overrideRecipients)
            : $setting->parsedEmailRecipients();

        if (count($recipients) === 0) {
            throw new RuntimeException('Enter at least one recipient email address in Backup Settings first.');
        }

        if (!$emailSetting->hasCompleteSmtpCredentials()) {
            throw new RuntimeException('SMTP mail server settings are incomplete. Configure SMTP in Email & Password Settings first.');
        }

        $tz = $setting->schedule_timezone ?: 'Asia/Kolkata';
        $timestampLabel = ($backup->created_at ?? now())->copy()->timezone($tz)->format('d.m.Y h:i A');

        $this->deliverEmailAttachment(
            $backup,
            (string) $backup->absoluteLocalPath(),
            $recipients,
            $emailSetting,
            $setting->password_hint ?: null,
            (bool) $setting->include_checksum_in_email,
            $timestampLabel
        );

        $backup->update([
            'status' => 'emailed',
            'emailed_to' => implode(', ', $recipients),
            'emailed_at' => now(),
            'error_message' => null,
        ]);

        $setting->update([
            'last_success_at' => now(),
            'last_error' => null,
        ]);

        AuditService::log(
            'backup.emailed',
            'DatabaseBackup',
            $backup->id,
            "Protected backup {$backup->file_name} emailed to ".implode(', ', $recipients)
        );

        return $backup->fresh();
    }

    /**
     * @return array{local_pruned: int}
     */
    public function pruneOldBackups(?DatabaseBackupSetting $setting = null): array
    {
        $setting = $setting ?? DatabaseBackupSetting::current();
        $localPruned = 0;

        $latestSuccessfulId = DatabaseBackup::query()
            ->whereIn('status', ['emailed', 'uploaded', 'local_only'])
            ->latest('id')
            ->value('id');

        if ($setting->local_retention_days > 0) {
            $localCutoff = now()->subDays($setting->local_retention_days);
            $oldLocals = DatabaseBackup::query()
                ->whereNull('local_deleted_at')
                ->whereNotNull('disk_path')
                ->where('status', '!=', 'running')
                ->where('created_at', '<', $localCutoff)
                ->when($latestSuccessfulId, fn ($q) => $q->where('id', '!=', $latestSuccessfulId))
                ->get();

            foreach ($oldLocals as $record) {
                $path = $record->absoluteLocalPath();
                if ($path && is_file($path)) {
                    @unlink($path);
                }
                $record->update(['local_deleted_at' => now()]);
                $localPruned++;
            }

            // Prune any orphaned archives in the backups directory past retention.
            $dir = (string) config('backup.local_directory', storage_path('app/private/backups'));
            if (is_dir($dir)) {
                $cutoffTs = $localCutoff->timestamp;
                $keepPath = $latestSuccessfulId
                    ? DatabaseBackup::find($latestSuccessfulId)?->absoluteLocalPath()
                    : null;

                $patterns = [
                    $dir.DIRECTORY_SEPARATOR.'*.zip',
                    $dir.DIRECTORY_SEPARATOR.'*.sql.gz',
                ];

                foreach ($patterns as $pattern) {
                    foreach (glob($pattern) ?: [] as $file) {
                        if ($keepPath && realpath($file) === realpath($keepPath)) {
                            continue;
                        }
                        if (@filemtime($file) < $cutoffTs) {
                            @unlink($file);
                        }
                    }
                }
            }
        }

        return [
            'local_pruned' => $localPruned,
        ];
    }

    /**
     * @param  list<string>  $recipients
     */
    private function deliverEmailAttachment(
        DatabaseBackup $backup,
        string $archivePath,
        array $recipients,
        EmailSecuritySetting $emailSetting,
        ?string $passwordHint,
        bool $includeChecksum,
        string $createdAtIst
    ): void {
        $this->emailOtpService->applyMailerConfiguration($emailSetting);

        Mail::to($recipients)->send(new DatabaseBackupMail(
            archivePath: $archivePath,
            fileName: $backup->file_name,
            databaseDriver: $backup->database_driver,
            databaseName: $backup->database_name,
            humanSize: $backup->humanFileSize(),
            triggerType: $backup->trigger_type,
            createdAtIst: $createdAtIst,
            sha256Checksum: $backup->sha256_checksum,
            passwordHint: $passwordHint,
            includeChecksum: $includeChecksum,
            replyToEmail: $emailSetting->reply_to_address ?: null,
            senderFromAddress: $emailSetting->from_address,
            senderFromName: $emailSetting->from_name ?: 'Guru Hospital Backups',
        ));
    }

    private function packageProtectedZip(
        string $sourceSqlPath,
        string $targetZipPath,
        string $innerSqlName,
        string $password
    ): void {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to create password-protected backup files.');
        }

        $zip = new ZipArchive();
        $openCode = $zip->open($targetZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openCode !== true) {
            throw new RuntimeException("Unable to create protected ZIP archive (code: {$openCode}).");
        }

        try {
            if (!$zip->addFile($sourceSqlPath, $innerSqlName)) {
                throw new RuntimeException('Failed adding SQL dump inside protected ZIP archive.');
            }

            $zip->setCompressionName($innerSqlName, ZipArchive::CM_DEFLATE, 9);

            if (!defined('ZipArchive::EM_AES_256')) {
                throw new RuntimeException('AES-256 ZIP encryption is not supported by this PHP ZipArchive build.');
            }
            $cipher = ZipArchive::EM_AES_256;

            if (!$zip->setEncryptionName($innerSqlName, $cipher, $password)) {
                throw new RuntimeException('Failed applying password encryption to backup archive.');
            }
        } finally {
            $zip->close();
        }

        // Verify resulting archive actually contains encrypted SQL entry
        $verify = new ZipArchive();
        if ($verify->open($targetZipPath) !== true) {
            throw new RuntimeException('Created backup ZIP archive could not be reopened for verification.');
        }

        try {
            $stat = $verify->statName($innerSqlName);
            if (!$stat || (int) ($stat['encryption_method'] ?? 0) === 0) {
                @unlink($targetZipPath);
                throw new RuntimeException('Backup ZIP encryption verification failed.');
            }
        } finally {
            $verify->close();
        }
    }

    private function compressSqlFileToGzip(string $sourceSqlPath, string $targetGzPath): void
    {
        $in = fopen($sourceSqlPath, 'rb');
        $out = gzopen($targetGzPath, 'wb9');
        if ($in === false || $out === false) {
            if (is_resource($in)) {
                fclose($in);
            }
            if ($out !== false) {
                gzclose($out);
            }
            throw new RuntimeException("Unable to compress safety backup {$targetGzPath}.");
        }

        try {
            while (!feof($in)) {
                $chunk = fread($in, 65536);
                if ($chunk !== false && $chunk !== '') {
                    gzwrite($out, $chunk);
                }
            }
        } finally {
            fclose($in);
            gzclose($out);
        }
    }

    private function writeSqlDump(
        string $connectionName,
        string $driver,
        array $config,
        string $targetSqlPath
    ): void {
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            if ($this->tryMysqldumpToFile($config, $targetSqlPath)) {
                return;
            }
            $this->dumpMySqlViaPdo($connectionName, $config, $targetSqlPath);
            return;
        }

        if ($driver === 'sqlite') {
            $this->dumpSqliteViaPdo($connectionName, $config, $targetSqlPath);
            return;
        }

        if ($driver === 'pgsql') {
            if ($this->tryPgDumpToFile($config, $targetSqlPath)) {
                return;
            }
        }

        throw new RuntimeException("Unsupported database driver for backup: {$driver}");
    }

    private function tryMysqldumpToFile(array $config, string $targetSqlPath): bool
    {
        $binary = $this->findBinary([
            'mysqldump',
            '/usr/bin/mysqldump',
            '/usr/local/bin/mysqldump',
            'C:\\xampp\\mysql\\bin\\mysqldump.exe',
            'C:\\laragon\\bin\\mysql\\mysqldump.exe',
        ]);

        if (!$binary) {
            return false;
        }

        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (string) ($config['port'] ?? '3306');
        $database = (string) ($config['database'] ?? '');
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');
        $socket = (string) ($config['unix_socket'] ?? '');

        if ($database === '' || $username === '') {
            return false;
        }

        $args = [
            $binary,
            '--single-transaction',
            '--routines',
            '--triggers',
            '--quick',
            '--hex-blob',
            '--default-character-set=utf8mb4',
            '--user='.$username,
        ];

        if ($socket !== '') {
            $args[] = '--socket='.$socket;
        } else {
            $args[] = '--host='.$host;
            $args[] = '--port='.$port;
        }

        $args[] = $database;

        $env = $password !== '' ? ['MYSQL_PWD' => $password] : [];
        $fh = fopen($targetSqlPath, 'wb');
        if ($fh === false) {
            return false;
        }

        $process = new Process($args, null, $env, null, 300);
        try {
            $process->run(function (string $type, string $buffer) use ($fh): void {
                if ($type === Process::OUT && $buffer !== '') {
                    fwrite($fh, $buffer);
                }
            });
            fclose($fh);

            if ($process->isSuccessful() && is_file($targetSqlPath) && filesize($targetSqlPath) > 0) {
                return true;
            }
        } catch (\Throwable) {
            @fclose($fh);
        }

        @unlink($targetSqlPath);
        return false;
    }

    private function tryPgDumpToFile(array $config, string $targetSqlPath): bool
    {
        $binary = $this->findBinary(['pg_dump', '/usr/bin/pg_dump', '/usr/local/bin/pg_dump']);
        if (!$binary) {
            return false;
        }

        $args = [
            $binary,
            '--no-owner',
            '--no-privileges',
            '-h', (string) ($config['host'] ?? '127.0.0.1'),
            '-p', (string) ($config['port'] ?? '5432'),
            '-U', (string) ($config['username'] ?? ''),
            (string) ($config['database'] ?? ''),
        ];

        $env = !empty($config['password']) ? ['PGPASSWORD' => (string) $config['password']] : [];
        $fh = fopen($targetSqlPath, 'wb');
        if ($fh === false) {
            return false;
        }

        $process = new Process($args, null, $env, null, 300);
        try {
            $process->run(function (string $type, string $buffer) use ($fh): void {
                if ($type === Process::OUT && $buffer !== '') {
                    fwrite($fh, $buffer);
                }
            });
            fclose($fh);

            if ($process->isSuccessful() && is_file($targetSqlPath) && filesize($targetSqlPath) > 0) {
                return true;
            }
        } catch (\Throwable) {
            @fclose($fh);
        }

        @unlink($targetSqlPath);
        return false;
    }

    private function dumpMySqlViaPdo(string $connectionName, array $config, string $targetSqlPath): void
    {
        $pdo = DB::connection($connectionName)->getPdo();
        $database = (string) ($config['database'] ?? 'mysql');

        $fh = fopen($targetSqlPath, 'wb');
        if ($fh === false) {
            throw new RuntimeException("Unable to open temporary SQL dump target {$targetSqlPath}.");
        }

        try {
            fwrite($fh, "-- Guru Hospital Database Backup (MySQL PDO)\n");
            fwrite($fh, "-- Database: {$database}\n");
            fwrite($fh, '-- Generated: '.now('Asia/Kolkata')->toIso8601String()."\n\n");
            fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            $tablesStmt = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
            $tables = $tablesStmt ? $tablesStmt->fetchAll(PDO::FETCH_COLUMN, 0) : [];

            foreach ($tables as $table) {
                $quotedTable = '`'.str_replace('`', '``', (string) $table).'`';
                $createStmt = $pdo->query("SHOW CREATE TABLE {$quotedTable}");
                $createRow = $createStmt ? $createStmt->fetch(PDO::FETCH_NUM) : null;
                if (!$createRow || empty($createRow[1])) {
                    continue;
                }

                fwrite($fh, "-- Table: {$table}\n");
                fwrite($fh, "DROP TABLE IF EXISTS {$quotedTable};\n");
                fwrite($fh, $createRow[1].";\n\n");

                $this->writeTableInserts($pdo, (string) $table, $fh, '`');
            }

            fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            fclose($fh);
        }
    }

    private function dumpSqliteViaPdo(string $connectionName, array $config, string $targetSqlPath): void
    {
        $pdo = DB::connection($connectionName)->getPdo();
        $database = (string) ($config['database'] ?? 'sqlite');

        $fh = fopen($targetSqlPath, 'wb');
        if ($fh === false) {
            throw new RuntimeException("Unable to open temporary SQL dump target {$targetSqlPath}.");
        }

        try {
            fwrite($fh, "-- Guru Hospital Database Backup (SQLite PDO)\n");
            fwrite($fh, "-- Database: {$database}\n");
            fwrite($fh, '-- Generated: '.now('Asia/Kolkata')->toIso8601String()."\n\n");
            fwrite($fh, "PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n\n");

            $tablesStmt = $pdo->query(
                "SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
            );
            $tables = $tablesStmt ? $tablesStmt->fetchAll(PDO::FETCH_ASSOC) : [];

            foreach ($tables as $tableInfo) {
                $table = (string) $tableInfo['name'];
                $createSql = (string) ($tableInfo['sql'] ?? '');
                if ($createSql === '') {
                    continue;
                }

                $quotedTable = '"'.str_replace('"', '""', $table).'"';
                fwrite($fh, "-- Table: {$table}\n");
                fwrite($fh, "DROP TABLE IF EXISTS {$quotedTable};\n");
                fwrite($fh, $createSql.";\n\n");

                $this->writeTableInserts($pdo, $table, $fh, '"');
            }

            $indexStmt = $pdo->query(
                "SELECT sql FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY name"
            );
            $indexes = $indexStmt ? $indexStmt->fetchAll(PDO::FETCH_COLUMN, 0) : [];
            if (!empty($indexes)) {
                fwrite($fh, "-- Indexes\n");
                foreach ($indexes as $indexSql) {
                    fwrite($fh, $indexSql.";\n");
                }
                fwrite($fh, "\n");
            }

            fwrite($fh, "COMMIT;\nPRAGMA foreign_keys=ON;\n");
        } finally {
            fclose($fh);
        }
    }

    /**
     * @param resource $fh
     */
    private function writeTableInserts(PDO $pdo, string $table, $fh, string $identQuote): void
    {
        $q = fn (string $name): string => $identQuote.str_replace($identQuote, $identQuote.$identQuote, $name).$identQuote;
        $quotedTable = $q($table);

        $stmt = $pdo->query("SELECT * FROM {$quotedTable}");
        if (!$stmt) {
            return;
        }

        $columns = null;
        $batch = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if ($columns === null) {
                $columns = implode(', ', array_map($q, array_keys($row)));
            }

            $values = [];
            foreach ($row as $value) {
                if ($value === null) {
                    $values[] = 'NULL';
                } elseif (is_int($value) || is_float($value)) {
                    $values[] = (string) $value;
                } elseif (is_bool($value)) {
                    $values[] = $value ? '1' : '0';
                } else {
                    $values[] = $pdo->quote((string) $value);
                }
            }

            $batch[] = '('.implode(', ', $values).')';
            if (count($batch) >= 200) {
                fwrite($fh, "INSERT INTO {$quotedTable} ({$columns}) VALUES\n".implode(",\n", $batch).";\n");
                $batch = [];
            }
        }

        if (!empty($batch) && $columns !== null) {
            fwrite($fh, "INSERT INTO {$quotedTable} ({$columns}) VALUES\n".implode(",\n", $batch).";\n\n");
        }
    }

    /**
     * @param  list<string>  $rawList
     * @return list<string>
     */
    private function normalizeRecipientList(array $rawList): array
    {
        $clean = [];
        foreach ($rawList as $item) {
            $email = mb_strtolower(trim($item));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $clean[$email] = $email;
            }
        }

        return array_values($clean);
    }

    private function resolveDatabaseLabel(string $driver, array $config): string
    {
        $db = (string) ($config['database'] ?? $driver);
        if ($driver === 'sqlite' && $db !== ':memory:') {
            return basename($db);
        }

        return $db !== '' ? $db : $driver;
    }

    private function findBinary(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (str_contains($candidate, DIRECTORY_SEPARATOR) || str_contains($candidate, '/')) {
                if (is_file($candidate)) {
                    return $candidate;
                }
                continue;
            }

            $check = new Process([PHP_OS_FAMILY === 'Windows' ? 'where' : 'which', $candidate]);
            $check->run();
            if ($check->isSuccessful()) {
                $resolved = trim(strtok($check->getOutput(), "\r\n") ?: '');
                if ($resolved !== '') {
                    return $resolved;
                }
            }
        }

        return null;
    }
}
