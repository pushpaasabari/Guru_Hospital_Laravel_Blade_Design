<?php

namespace App\Http\Controllers;

use App\Models\DatabaseBackup;
use App\Models\DatabaseBackupSetting;
use App\Models\EmailSecuritySetting;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DatabaseBackupService;
use App\Services\DatabaseRestoreService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DatabaseBackupController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request);

        $setting = DatabaseBackupSetting::current();
        $emailSetting = EmailSecuritySetting::current();

        $backups = DatabaseBackup::query()
            ->with(['triggeredByUser:id,name', 'restoredByUser:id,name'])
            ->latest('id')
            ->paginate(15)
            ->through(fn (DatabaseBackup $backup) => $this->serializeBackupRow($backup));

        $localDir = (string) config('backup.local_directory', storage_path('app/private/backups'));
        $localBytes = 0;
        if (is_dir($localDir)) {
            foreach ([
                $localDir.DIRECTORY_SEPARATOR.'*.zip',
                $localDir.DIRECTORY_SEPARATOR.'*.sql.gz',
            ] as $pattern) {
                foreach (glob($pattern) ?: [] as $file) {
                    $localBytes += (int) @filesize($file);
                }
            }
        }

        $tz = $setting->schedule_timezone ?: 'Asia/Kolkata';
        $time = $setting->schedule_time ?: '02:00';
        $nextRun = $this->computeNextRun($time, $tz);

        return Inertia::render('Backups/Index', [
            'settings' => $setting->toSafeArray($emailSetting),
            'backups' => $backups,
            'stats' => [
                'total_backups' => DatabaseBackup::count(),
                'emailed_count' => DatabaseBackup::where('status', 'emailed')->count(),
                'failed_count' => DatabaseBackup::where('status', 'failed')->count(),
                'local_storage_human' => $this->formatBytes($localBytes),
                'database_driver' => (string) config('database.default'),
                'next_scheduled_run' => $setting->enabled ? $nextRun->format('d.m.Y h:i A T') : 'Paused',
                'cron_command' => '* * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1',
            ],
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $user = $this->authorizeAdmin($request);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'email_delivery_enabled' => ['required', 'boolean'],
            'schedule_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'schedule_timezone' => ['required', 'timezone'],
            'local_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'email_recipients' => ['nullable', 'string', 'max:1000'],
            'backup_password' => ['nullable', 'string', 'min:6', 'max:100'],
            'password_hint' => ['nullable', 'string', 'max:120'],
            'include_checksum_in_email' => ['required', 'boolean'],
        ]);

        $rawRecipients = trim((string) ($validated['email_recipients'] ?? ''));
        $normalizedRecipients = $this->validateRecipientEmails($rawRecipients);

        $setting = DatabaseBackupSetting::current();

        $newPassword = trim((string) ($validated['backup_password'] ?? ''));
        if ($validated['email_delivery_enabled'] && !$setting->hasBackupPassword() && $newPassword === '') {
            throw ValidationException::withMessages([
                'backup_password' => 'Set an Archive Encryption Password (minimum 6 characters) to protect emailed backups.',
            ]);
        }

        if ($validated['email_delivery_enabled'] && count($normalizedRecipients) === 0) {
            throw ValidationException::withMessages([
                'email_recipients' => 'Enter at least one valid recipient email address for backup delivery.',
            ]);
        }

        $setting->enabled = (bool) $validated['enabled'];
        $setting->email_delivery_enabled = (bool) $validated['email_delivery_enabled'];
        $setting->schedule_time = $validated['schedule_time'];
        $setting->schedule_timezone = $validated['schedule_timezone'];
        $setting->local_retention_days = (int) $validated['local_retention_days'];
        $setting->email_recipients = count($normalizedRecipients) > 0 ? implode(', ', $normalizedRecipients) : null;
        $setting->password_hint = trim((string) ($validated['password_hint'] ?? '')) ?: null;
        $setting->include_checksum_in_email = (bool) $validated['include_checksum_in_email'];

        if ($newPassword !== '') {
            $setting->setBackupPassword($newPassword);
        }

        $setting->updated_by = $user->id;
        $setting->save();

        app(DatabaseBackupService::class)->invalidateCatchupCache();

        AuditService::log(
            'backup.settings_updated',
            'DatabaseBackupSetting',
            $setting->id,
            "Database backup settings updated by {$user->name} (schedule: {$setting->schedule_time} {$setting->schedule_timezone}, email: "
                .($setting->email_delivery_enabled ? 'enabled' : 'disabled').')'
        );

        return redirect()->route('backups.index')
            ->with('status', 'Database backup & encryption settings saved successfully.');
    }

    public function runNow(Request $request, DatabaseBackupService $backupService): RedirectResponse
    {
        $user = $this->authorizeAdmin($request);
        $localOnly = $request->boolean('local_only', false);

        $backup = $backupService->runBackup('manual', $user->id, $localOnly);

        if ($backup->status === 'failed') {
            return redirect()->route('backups.index')
                ->with('error', "Backup failed: {$backup->error_message}");
        }

        if ($backup->status === 'emailed') {
            return redirect()->route('backups.index')
                ->with('status', "Protected backup '{$backup->file_name}' ({$backup->humanFileSize()}) created and sent to {$backup->emailed_to}.");
        }

        return redirect()->route('backups.index')
            ->with('status', "Protected local backup '{$backup->file_name}' ({$backup->humanFileSize()}) created. ".($backup->error_message ?? ''));
    }

    public function sendEmail(
        Request $request,
        DatabaseBackup $databaseBackup,
        DatabaseBackupService $backupService
    ): RedirectResponse {
        $user = $this->authorizeAdmin($request);

        $validated = $request->validate([
            'recipient_email' => ['nullable', 'string', 'max:500'],
        ]);

        $override = null;
        $rawRecipient = trim((string) ($validated['recipient_email'] ?? ''));
        if ($rawRecipient !== '') {
            $override = $this->validateRecipientEmails($rawRecipient, 'recipient_email');
        }

        try {
            $updated = $backupService->sendExistingBackupToEmail($databaseBackup, $override, $user->id);

            return redirect()->route('backups.index')
                ->with('status', "Protected backup '{$updated->file_name}' emailed to {$updated->emailed_to}.");
        } catch (\Throwable $e) {
            return redirect()->route('backups.index')
                ->with('error', 'Unable to email backup: '.$e->getMessage());
        }
    }

    public function download(Request $request, DatabaseBackup $databaseBackup): BinaryFileResponse
    {
        $user = $this->authorizeAdmin($request);

        if (!$databaseBackup->localFileExists()) {
            abort(404, 'Local backup archive has been pruned or is no longer available.');
        }

        $path = $databaseBackup->absoluteLocalPath();
        AuditService::log(
            'backup.downloaded',
            'DatabaseBackup',
            $databaseBackup->id,
            "Database backup {$databaseBackup->file_name} downloaded by {$user->name}"
        );

        $contentType = str_ends_with(strtolower($databaseBackup->file_name), '.zip')
            ? 'application/zip'
            : 'application/gzip';

        return response()->download((string) $path, $databaseBackup->file_name, [
            'Content-Type' => $contentType,
        ]);
    }

    public function destroy(Request $request, DatabaseBackup $databaseBackup): RedirectResponse
    {
        $user = $this->authorizeAdmin($request);

        $localPath = $databaseBackup->absoluteLocalPath();
        if ($localPath && is_file($localPath)) {
            @unlink($localPath);
        }

        $fileName = $databaseBackup->file_name;
        $id = $databaseBackup->id;
        $databaseBackup->delete();

        AuditService::log(
            'backup.deleted',
            'DatabaseBackup',
            $id,
            "Database backup record {$fileName} deleted by {$user->name}"
        );

        return redirect()->route('backups.index')
            ->with('status', "Backup record '{$fileName}' removed.");
    }

    public function restorePage(Request $request): Response
    {
        $this->authorizeAdmin($request);

        $setting = DatabaseBackupSetting::current();
        $emailSetting = EmailSecuritySetting::current();

        $availableBackups = DatabaseBackup::query()
            ->with(['triggeredByUser:id,name', 'restoredByUser:id,name'])
            ->where('status', '!=', 'failed')
            ->where('status', '!=', 'running')
            ->latest('id')
            ->take(50)
            ->get()
            ->map(fn (DatabaseBackup $backup) => $this->serializeBackupRow($backup))
            ->filter(fn (array $row) => $row['has_local_file'])
            ->values()
            ->all();

        $connectionName = (string) config('database.default');
        $databaseName = (string) config("database.connections.{$connectionName}.database", $connectionName);
        if ($connectionName === 'sqlite' && $databaseName !== ':memory:') {
            $databaseName = basename($databaseName);
        }

        return Inertia::render('Backups/Restore', [
            'backups' => $availableBackups,
            'settings' => $setting->toSafeArray($emailSetting),
            'stats' => [
                'database_driver' => $connectionName,
                'database_name' => $databaseName,
                'max_upload_mb' => (int) ceil((int) config('backup.max_restore_upload_kb', 102400) / 1024),
                'available_count' => count($availableBackups),
            ],
        ]);
    }

    public function restoreFromBackup(
        Request $request,
        DatabaseBackup $databaseBackup,
        DatabaseRestoreService $restoreService,
        DatabaseBackupService $backupService
    ): RedirectResponse {
        $user = $this->authorizeAdmin($request);

        if (!$databaseBackup->localFileExists()) {
            return redirect()->route('backups.restore.index')
                ->with('error', 'The selected local backup archive no longer exists on disk.');
        }

        $validated = $request->validate([
            'archive_password' => ['nullable', 'string', 'max:200'],
            'admin_password' => ['required', 'string', 'max:128'],
            'confirm_text' => ['required', 'in:RESTORE'],
        ], [
            'confirm_text.in' => 'Type RESTORE in uppercase to confirm replacing the live database.',
        ]);

        $this->assertAdminPassword($user, (string) $validated['admin_password']);

        try {
            $summary = $restoreService->restoreFromArchive(
                (string) $databaseBackup->absoluteLocalPath(),
                $databaseBackup->file_name,
                $validated['archive_password'] ?? null,
                $user->id,
                $backupService,
                $databaseBackup,
                true
            );

            $preMsg = $summary['pre_restore_file']
                ? " Pre-restore safety snapshot saved as '{$summary['pre_restore_file']}'."
                : '';

            $detail = ($summary['converted_from'] ?? null) === 'mysql'
                ? "MySQL backup converted to SQLite; {$summary['rows_restored']} row(s) across {$summary['tables_restored']} table(s)"
                : "{$summary['statements_executed']} statements";

            return redirect()->route('backups.restore.index')
                ->with('status', "Database restored cleanly from '{$databaseBackup->file_name}' ({$detail}).{$preMsg}");
        } catch (\Throwable $e) {
            return back()->withErrors([
                'archive_password' => $e->getMessage(),
            ]);
        }
    }

    public function restoreFromUpload(
        Request $request,
        DatabaseRestoreService $restoreService,
        DatabaseBackupService $backupService
    ): RedirectResponse {
        $user = $this->authorizeAdmin($request);

        $maxKb = (int) config('backup.max_restore_upload_kb', 102400);
        $validated = $request->validate([
            'backup_file' => ['required', 'file', "max:{$maxKb}"],
            'archive_password' => ['nullable', 'string', 'max:200'],
            'admin_password' => ['required', 'string', 'max:128'],
            'confirm_text' => ['required', 'in:RESTORE'],
        ], [
            'confirm_text.in' => 'Type RESTORE in uppercase to confirm replacing the live database.',
        ]);

        $this->assertAdminPassword($user, (string) $validated['admin_password']);

        $file = $request->file('backup_file');
        $originalName = $file ? (string) $file->getClientOriginalName() : '';
        $lowerName = mb_strtolower($originalName);

        if (!str_ends_with($lowerName, '.zip') && !str_ends_with($lowerName, '.sql.gz') && !str_ends_with($lowerName, '.gz') && !str_ends_with($lowerName, '.sql')) {
            throw ValidationException::withMessages([
                'backup_file' => 'Upload a valid protected .zip, .sql.gz, or .sql database backup file.',
            ]);
        }

        try {
            $summary = $restoreService->restoreFromArchive(
                (string) $file->getRealPath(),
                $originalName,
                $validated['archive_password'] ?? null,
                $user->id,
                $backupService,
                null,
                true
            );

            $preMsg = $summary['pre_restore_file']
                ? " Pre-restore safety snapshot saved as '{$summary['pre_restore_file']}'."
                : '';

            $detail = ($summary['converted_from'] ?? null) === 'mysql'
                ? "MySQL backup converted to SQLite; {$summary['rows_restored']} row(s) across {$summary['tables_restored']} table(s)"
                : "{$summary['statements_executed']} statements";

            return redirect()->route('backups.restore.index')
                ->with('status', "Database restored cleanly from uploaded file '{$originalName}' ({$detail}).{$preMsg}");
        } catch (\Throwable $e) {
            return back()->withErrors([
                'backup_file' => $e->getMessage(),
            ]);
        }
    }

    private function authorizeAdmin(Request $request): User
    {
        $user = $request->user();
        if (!$user || !$user->isSuperAdmin()) {
            abort(403, 'Only Super Admin can access database backups and restore.');
        }

        return $user;
    }

    private function assertAdminPassword(User $user, string $plainPassword): void
    {
        if (!Hash::check($plainPassword, (string) $user->password)) {
            throw ValidationException::withMessages([
                'admin_password' => 'Your current administrator password is incorrect.',
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private function validateRecipientEmails(string $rawInput, string $errorField = 'email_recipients'): array
    {
        if (trim($rawInput) === '') {
            return [];
        }

        $parts = preg_split('/[\s,;]+/', trim($rawInput)) ?: [];
        $valid = [];

        foreach ($parts as $part) {
            $email = mb_strtolower(trim($part));
            if ($email === '') {
                continue;
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    $errorField => "Invalid email address: '{$part}'.",
                ]);
            }
            $valid[$email] = $email;
        }

        return array_values($valid);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeBackupRow(DatabaseBackup $backup): array
    {
        return [
            'id' => $backup->id,
            'file_name' => $backup->file_name,
            'archive_format' => $backup->archive_format ?: DatabaseBackup::FORMAT_SQL_GZ,
            'is_password_protected' => (bool) $backup->is_password_protected,
            'database_driver' => $backup->database_driver,
            'database_name' => $backup->database_name,
            'file_size_bytes' => $backup->file_size_bytes,
            'human_size' => $backup->humanFileSize(),
            'sha256_checksum' => $backup->sha256_checksum,
            'status' => $backup->status,
            'trigger_type' => $backup->trigger_type,
            'triggered_by_name' => $backup->triggeredByUser?->name ?? match ($backup->trigger_type) {
                'scheduled' => 'Daily Scheduler',
                'auto_catchup' => 'Web Auto Catch-Up',
                default => 'System',
            },
            'has_local_file' => $backup->localFileExists(),
            'emailed_to' => $backup->emailed_to,
            'emailed_at' => $backup->emailed_at?->toIso8601String(),
            'local_deleted_at' => $backup->local_deleted_at?->toIso8601String(),
            'restored_at' => $backup->restored_at?->toIso8601String(),
            'restored_by_name' => $backup->restoredByUser?->name,
            'duration_ms' => $backup->duration_ms,
            'error_message' => $backup->error_message,
            'started_at' => $backup->started_at?->toIso8601String(),
            'completed_at' => $backup->completed_at?->toIso8601String(),
            'created_at' => $backup->created_at?->toIso8601String(),
        ];
    }

    private function computeNextRun(string $time, string $timezone): Carbon
    {
        try {
            $now = now($timezone);
            [$hour, $minute] = array_map('intval', explode(':', $time));
            $candidate = $now->copy()->setTime($hour, $minute, 0);
            if ($candidate->lessThanOrEqualTo($now)) {
                $candidate->addDay();
            }
            return $candidate;
        } catch (\Throwable) {
            return now('Asia/Kolkata')->addDay()->setTime(2, 0, 0);
        }
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return number_format($bytes / (1024 * 1024), 2).' MB';
    }
}
