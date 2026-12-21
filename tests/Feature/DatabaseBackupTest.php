<?php

namespace Tests\Feature;

use App\Mail\DatabaseBackupMail;
use App\Models\Admission;
use App\Models\DatabaseBackup;
use App\Models\DatabaseBackupSetting;
use App\Models\EmailSecuritySetting;
use App\Models\User;
use App\Services\DatabaseBackupService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class DatabaseBackupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $standardAdmin;
    private User $nurse;
    private User $doctor;
    private User $auditor;
    private string $testBackupDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testBackupDir = storage_path('app/private/test_backups_'.uniqid());
        config(['backup.local_directory' => $this->testBackupDir]);

        $this->admin = User::create([
            'name' => 'Hospital Super Admin',
            'email' => 'admin@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->standardAdmin = User::create([
            'name' => 'Standard Admin',
            'email' => 'standard.admin@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'administrator',
            'is_active' => true,
        ]);

        $this->nurse = User::create([
            'name' => 'Nurse Anitha',
            'email' => 'nurse@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'nursing_staff',
            'is_active' => true,
        ]);

        $this->doctor = User::create([
            'name' => 'Dr. Ambika',
            'email' => 'doctor@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        $this->auditor = User::create([
            'name' => 'Auditor',
            'email' => 'auditor@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'auditor',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->testBackupDir);
        parent::tearDown();
    }

    public function test_only_administrator_can_access_backup_and_restore_endpoints_and_secrets_are_not_leaked(): void
    {
        $this->get(route('backups.index'))->assertRedirect(route('login'));
        $this->get(route('backups.restore.index'))->assertRedirect(route('login'));

        foreach ([$this->standardAdmin, $this->nurse, $this->doctor, $this->auditor] as $user) {
            $this->actingAs($user)->get(route('backups.index'))->assertForbidden();
            $this->actingAs($user)->put(route('backups.settings.update'), [])->assertForbidden();
            $this->actingAs($user)->post(route('backups.run'))->assertForbidden();
            $this->actingAs($user)->get(route('backups.restore.index'))->assertForbidden();
            $this->actingAs($user)->post(route('backups.restore.upload'), [])->assertForbidden();
        }

        $setting = DatabaseBackupSetting::current();
        $setting->email_recipients = 'vault@guruhospital.local';
        $setting->setBackupPassword('TopSecretArchive#2026');
        $setting->password_hint = 'Stored in Hospital Vault';
        $setting->save();

        $this->actingAs($this->admin)
            ->get(route('backups.index'))
            ->assertOk()
            ->assertDontSee('TopSecretArchive#2026', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Backups/Index')
                ->where('settings.has_backup_password', true)
                ->where('settings.email_recipients', 'vault@guruhospital.local')
                ->where('settings.password_hint', 'Stored in Hospital Vault')
            );
    }

    public function test_admin_can_save_backup_email_recipients_and_encryption_password(): void
    {
        // Reject invalid email or missing password when email delivery enabled
        $this->actingAs($this->admin)
            ->put(route('backups.settings.update'), [
                'enabled' => true,
                'email_delivery_enabled' => true,
                'schedule_time' => '03:15',
                'schedule_timezone' => 'Asia/Kolkata',
                'local_retention_days' => 14,
                'email_recipients' => 'not-an-email',
                'backup_password' => 'StrongPass#99',
                'include_checksum_in_email' => true,
            ])
            ->assertSessionHasErrors('email_recipients');

        // Save valid configuration
        $response = $this->actingAs($this->admin)
            ->put(route('backups.settings.update'), [
                'enabled' => true,
                'email_delivery_enabled' => true,
                'schedule_time' => '03:15',
                'schedule_timezone' => 'Asia/Kolkata',
                'local_retention_days' => 21,
                'email_recipients' => 'admin@guruhospital.org, md@guruhospital.org',
                'backup_password' => 'GuruHospital#Backup2026',
                'password_hint' => 'Admin vault key',
                'include_checksum_in_email' => true,
            ]);

        $response->assertRedirect(route('backups.index'));

        $setting = DatabaseBackupSetting::current()->fresh();
        $this->assertTrue($setting->enabled);
        $this->assertTrue($setting->email_delivery_enabled);
        $this->assertEquals('03:15', $setting->schedule_time);
        $this->assertEquals(21, $setting->local_retention_days);
        $this->assertEquals(['admin@guruhospital.org', 'md@guruhospital.org'], $setting->parsedEmailRecipients());
        $this->assertEquals('GuruHospital#Backup2026', $setting->getBackupPassword());
        $this->assertEquals('Admin vault key', $setting->password_hint);
    }

    public function test_backup_creates_aes256_password_protected_zip_and_emails_it_without_exposing_password(): void
    {
        Mail::fake();

        $this->configureSmtp();
        $setting = DatabaseBackupSetting::current();
        $setting->email_delivery_enabled = true;
        $setting->email_recipients = 'backup1@guruhospital.org, backup2@guruhospital.org';
        $setting->setBackupPassword('ProtectedZip!2026');
        $setting->password_hint = 'Vault #1';
        $setting->save();

        Admission::create([
            'patient_name' => 'EMAIL BACKUP PATIENT',
            'uhid' => 'UHID-EM-001',
            'ip_no' => 'IP-EM-001',
            'format' => 'general',
            'surgery_type' => 'other',
            'diagnosis' => 'Appendicitis',
            'admission_at' => now(),
            'created_by' => $this->admin->id,
            'status' => 'draft',
        ]);

        $this->artisan('db:backup')->assertExitCode(0);

        $backup = DatabaseBackup::latest('id')->first();
        $this->assertNotNull($backup);
        $this->assertEquals('emailed', $backup->status);
        $this->assertEquals(DatabaseBackup::FORMAT_ZIP_AES256, $backup->archive_format);
        $this->assertTrue($backup->is_password_protected);
        $this->assertStringEndsWith('.zip', $backup->file_name);
        $this->assertSame('backup1@guruhospital.org, backup2@guruhospital.org', $backup->emailed_to);
        $this->assertTrue($backup->localFileExists());

        // Verify ZIP requires the encryption password and contains actual SQL dump
        $zip = new ZipArchive();
        $this->assertTrue($zip->open((string) $backup->absoluteLocalPath()) === true);
        $entryName = $zip->getNameIndex(0);
        $stat = $zip->statIndex(0);
        $this->assertGreaterThan(0, (int) ($stat['encryption_method'] ?? 0));

        $zip->setPassword('wrong-password');
        $this->assertFalse(@$zip->getFromIndex(0));

        $zip->setPassword('ProtectedZip!2026');
        $sqlContent = $zip->getFromIndex(0);
        $zip->close();

        $this->assertIsString($sqlContent);
        $this->assertStringEndsWith('.sql', (string) $entryName);
        $this->assertStringContainsString('EMAIL BACKUP PATIENT', $sqlContent);
        $this->assertStringContainsString('UHID-EM-001', $sqlContent);

        // Verify email sent with ZIP attachment and archive password NOT leaked in HTML
        Mail::assertSent(DatabaseBackupMail::class, function (DatabaseBackupMail $mail) use ($backup) {
            $html = $mail->content()->htmlString;
            $attachments = $mail->attachments();

            return $mail->hasTo('backup1@guruhospital.org')
                && $mail->hasTo('backup2@guruhospital.org')
                && count($attachments) === 1
                && $mail->fileName === $backup->file_name
                && str_contains((string) $html, 'Vault #1')
                && !str_contains((string) $html, 'ProtectedZip!2026');
        });

        // Verify Admin can download the protected ZIP cleanly
        $download = $this->actingAs($this->admin)->get(route('backups.download', $backup));
        $download->assertOk();
        $this->assertStringContainsString('.zip', (string) $download->headers->get('Content-Disposition'));
    }

    public function test_admin_can_email_existing_local_protected_backup(): void
    {
        Mail::fake();
        $this->configureSmtp();

        $setting = DatabaseBackupSetting::current();
        $setting->setBackupPassword('LocalFirst!2026');
        $setting->save();

        // Create local snapshot without emailing first
        $this->actingAs($this->admin)
            ->post(route('backups.run'), ['local_only' => true])
            ->assertRedirect(route('backups.index'));

        $backup = DatabaseBackup::latest('id')->firstOrFail();
        $this->assertEquals('local_only', $backup->status);
        Mail::assertNothingSent();

        // Send existing protected ZIP to email
        $this->actingAs($this->admin)
            ->post(route('backups.email', $backup), [
                'recipient_email' => 'director@guruhospital.org',
            ])
            ->assertRedirect(route('backups.index'));

        $this->assertEquals('emailed', $backup->fresh()->status);
        $this->assertSame('director@guruhospital.org', $backup->fresh()->emailed_to);
        Mail::assertSent(DatabaseBackupMail::class, fn ($m) => $m->hasTo('director@guruhospital.org'));
    }

    public function test_restore_page_restores_protected_zip_from_saved_backup_and_upload_and_rejects_wrong_password(): void
    {
        File::ensureDirectoryExists($this->testBackupDir);

        $setting = DatabaseBackupSetting::current();
        $setting->setBackupPassword('RestoreKey#2026');
        $setting->password_hint = 'Restore Key Hint';
        $setting->save();

        // Baseline patient before backup
        $baselinePatient = Admission::create([
            'patient_name' => 'BASELINE BEFORE BACKUP',
            'uhid' => 'UHID-BASE-1',
            'ip_no' => 'IP-BASE-1',
            'format' => 'general',
            'surgery_type' => 'other',
            'diagnosis' => 'Baseline Case',
            'admission_at' => now(),
            'created_by' => $this->admin->id,
            'status' => 'draft',
        ]);

        $backup = app(DatabaseBackupService::class)->runBackup('manual', $this->admin->id, true);
        $this->assertTrue($backup->localFileExists());

        // Copy protected ZIP to temporary upload location so we can test upload restore too
        $uploadedZipCopy = $this->testBackupDir.DIRECTORY_SEPARATOR.'uploaded_copy.zip';
        copy((string) $backup->absoluteLocalPath(), $uploadedZipCopy);

        // Mutate database AFTER backup was taken
        $laterPatient = Admission::create([
            'patient_name' => 'LATER ADMISSION AFTER BACKUP',
            'uhid' => 'UHID-LATER-2',
            'ip_no' => 'IP-LATER-2',
            'format' => 'general',
            'surgery_type' => 'other',
            'diagnosis' => 'Later Case',
            'admission_at' => now(),
            'created_by' => $this->admin->id,
            'status' => 'draft',
        ]);

        // Visit Restore page
        $this->actingAs($this->admin)
            ->get(route('backups.restore.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Backups/Restore')
                ->where('settings.password_hint', 'Restore Key Hint')
            );

        // 1. Wrong archive password is rejected cleanly and later admission remains intact
        $this->actingAs($this->admin)
            ->post(route('backups.restore.stored', $backup), [
                'archive_password' => 'WrongPassword!',
                'admin_password' => 'Secret123!',
                'confirm_text' => 'RESTORE',
            ])
            ->assertSessionHasErrors('archive_password');

        $this->assertDatabaseHas('admissions', ['id' => $laterPatient->id]);

        // 2. Wrong admin password is rejected cleanly
        $this->actingAs($this->admin)
            ->post(route('backups.restore.stored', $backup), [
                'archive_password' => 'RestoreKey#2026',
                'admin_password' => 'WrongAdminPass',
                'confirm_text' => 'RESTORE',
            ])
            ->assertSessionHasErrors('admin_password');

        // 3. Valid restore from saved server backup reverts later admission and restores baseline
        $this->actingAs($this->admin)
            ->post(route('backups.restore.stored', $backup), [
                'archive_password' => 'RestoreKey#2026',
                'admin_password' => 'Secret123!',
                'confirm_text' => 'RESTORE',
            ])
            ->assertRedirect(route('backups.restore.index'));

        $this->assertDatabaseHas('admissions', ['id' => $baselinePatient->id, 'patient_name' => 'BASELINE BEFORE BACKUP']);
        $this->assertDatabaseMissing('admissions', ['uhid' => 'UHID-LATER-2']);

        // Create another post-backup change and test Upload Restore from protected .zip file
        Admission::create([
            'patient_name' => 'POST UPLOAD MUTATION',
            'uhid' => 'UHID-POST-3',
            'ip_no' => 'IP-POST-3',
            'format' => 'general',
            'surgery_type' => 'other',
            'diagnosis' => 'Mutation Case',
            'admission_at' => now(),
            'created_by' => $this->admin->id,
            'status' => 'draft',
        ]);

        $uploadedFile = new UploadedFile(
            $uploadedZipCopy,
            'emailed_protected_backup.zip',
            'application/zip',
            null,
            true
        );

        $this->actingAs($this->admin)
            ->post(route('backups.restore.upload'), [
                'backup_file' => $uploadedFile,
                'archive_password' => 'RestoreKey#2026',
                'admin_password' => 'Secret123!',
                'confirm_text' => 'RESTORE',
            ])
            ->assertRedirect(route('backups.restore.index'));

        $this->assertDatabaseHas('admissions', ['uhid' => 'UHID-BASE-1']);
        $this->assertDatabaseMissing('admissions', ['uhid' => 'UHID-POST-3']);
    }

    public function test_retention_cleanup_prunes_expired_local_archives_while_preserving_latest(): void
    {
        File::ensureDirectoryExists($this->testBackupDir);

        $setting = DatabaseBackupSetting::current();
        $setting->local_retention_days = 7;
        $setting->save();

        $oldPath = $this->testBackupDir.DIRECTORY_SEPARATOR.'old_backup.zip';
        $newPath = $this->testBackupDir.DIRECTORY_SEPARATOR.'new_backup.zip';
        file_put_contents($oldPath, 'PK_OLD');
        file_put_contents($newPath, 'PK_NEW');

        $oldBackup = DatabaseBackup::create([
            'file_name' => 'old_backup.zip',
            'archive_format' => DatabaseBackup::FORMAT_ZIP_AES256,
            'is_password_protected' => true,
            'disk_path' => 'old_backup.zip',
            'database_driver' => 'sqlite',
            'database_name' => 'test',
            'file_size_bytes' => 50,
            'status' => 'emailed',
            'trigger_type' => 'scheduled',
        ]);
        $oldBackup->created_at = now()->subDays(15);
        $oldBackup->save();

        $newBackup = DatabaseBackup::create([
            'file_name' => 'new_backup.zip',
            'archive_format' => DatabaseBackup::FORMAT_ZIP_AES256,
            'is_password_protected' => true,
            'disk_path' => 'new_backup.zip',
            'database_driver' => 'sqlite',
            'database_name' => 'test',
            'file_size_bytes' => 50,
            'status' => 'emailed',
            'trigger_type' => 'scheduled',
        ]);

        $res = app(DatabaseBackupService::class)->pruneOldBackups($setting);

        $this->assertEquals(1, $res['local_pruned']);
        $this->assertFileDoesNotExist($oldPath);
        $this->assertFileExists($newPath);
        $this->assertNotNull($oldBackup->fresh()->local_deleted_at);
        $this->assertNull($newBackup->fresh()->local_deleted_at);
    }

    public function test_daily_backup_command_is_registered_on_laravel_scheduler(): void
    {
        $schedule = app(Schedule::class);
        $events = collect($schedule->events());

        $backupEvent = $events->first(
            fn ($event) => str_contains((string) $event->command, 'db:backup')
        );

        $this->assertNotNull($backupEvent, 'Daily db:backup command must be scheduled in routes/console.php');
        $this->assertEquals('0 2 * * *', $backupEvent->expression);
        $this->assertEquals('Asia/Kolkata', $backupEvent->timezone);

        $catchupEvent = $events->first(
            fn ($event) => ($event->description ?? '') === 'database-backup-auto-catchup'
        );
        $this->assertNotNull($catchupEvent, '5-minute catch-up backup callback must be scheduled in routes/console.php');
        $this->assertEquals('*/5 * * * *', $catchupEvent->expression);
    }

    public function test_auto_backup_catchup_executes_missed_daily_schedule_once_and_respects_pause_or_missing_password(): void
    {
        Mail::fake();
        Cache::flush();
        $this->configureSmtp();

        Carbon::setTestNow(Carbon::create(2026, 12, 11, 10, 30, 0, 'Asia/Kolkata'));

        try {
            $setting = DatabaseBackupSetting::current();
            $setting->enabled = true;
            $setting->schedule_time = '02:00';
            $setting->schedule_timezone = 'Asia/Kolkata';
            $setting->email_delivery_enabled = true;
            $setting->email_recipients = 'vault@guruhospital.org';
            $setting->save();

            $service = app(DatabaseBackupService::class);

            // 1. Without encryption password, catch-up records actionable notice without creating broken archives
            $this->assertNull($service->runScheduledBackupIfDue('scheduled'));
            $this->assertSame(0, DatabaseBackup::count());
            $this->assertStringContainsString('Archive Protection Password', (string) $setting->fresh()->last_error);

            // Heartbeat recording check
            DatabaseBackupService::recordSchedulerHeartbeat();
            $this->assertNotNull(DatabaseBackupService::lastSchedulerHeartbeatAt());

            // 2. When paused, catch-up skips
            $setting->setBackupPassword('CatchUpSecret#2026');
            $setting->enabled = false;
            $setting->save();
            $this->assertFalse($service->isScheduledBackupDue());

            // 3. Enabled after 02:00 catches up missed daily backup cleanly and emails ZIP
            $setting->enabled = true;
            $setting->save();
            $this->assertTrue($service->isScheduledBackupDue());

            $backup = $service->runScheduledBackupIfDue('auto_catchup');
            $this->assertNotNull($backup);
            $this->assertEquals('emailed', $backup->status);
            $this->assertEquals('auto_catchup', $backup->trigger_type);
            Mail::assertSent(DatabaseBackupMail::class, 1);

            // 4. Same-day deduplication prevents running again on subsequent ticks or web requests
            $this->assertFalse($service->isScheduledBackupDue());
            $this->assertNull($service->runScheduledBackupIfDue('auto_catchup'));
            $this->assertSame(1, DatabaseBackup::count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_super_admin_can_restore_protected_mysql_pdo_backup_zip_into_sqlite(): void
    {
        File::ensureDirectoryExists($this->testBackupDir);

        // Create an existing local record that must be replaced on restore
        Admission::create([
            'patient_name' => 'LOCAL ONLY BEFORE MYSQL RESTORE',
            'uhid' => 'UHID-LOCAL-OLD',
            'ip_no' => 'IP-LOCAL-OLD',
            'format' => 'general',
            'surgery_type' => 'other',
            'diagnosis' => 'Old Local Case',
            'admission_at' => '2026-12-01 09:00:00',
            'created_by' => $this->admin->id,
            'status' => 'draft',
        ]);

        $adminPasswordHash = addslashes((string) $this->admin->password);
        $mysqlSql = <<<SQL
-- Guru Hospital Database Backup (MySQL PDO)
-- Database: guru_hospital_prod
-- Generated: 2026-12-20T19:51:42+05:30

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';

-- Table: users
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(50) NOT NULL DEFAULT 'doctor',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`, `is_active`) VALUES
(1, 'Hospital Super Admin', 'admin@guruhospital.local', '{$adminPasswordHash}', 'super_admin', 1),
(5, 'Prod Doctor', 'prod.doc@guruhospital.local', '{$adminPasswordHash}', 'doctor', 1);

-- Table: admissions
DROP TABLE IF EXISTS `admissions`;
CREATE TABLE `admissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `patient_name` varchar(160) NOT NULL,
  `uhid` varchar(60) NOT NULL,
  `ip_no` varchar(60) NOT NULL,
  `format` varchar(50) NOT NULL DEFAULT 'general',
  `surgery_type` varchar(50) NOT NULL DEFAULT 'other',
  `diagnosis` text NOT NULL,
  `consultant` varchar(255) DEFAULT NULL,
  `procedure_note` text,
  `discharge_advice` text,
  `blood_loss_ml` decimal(8,2) DEFAULT NULL,
  `admission_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `status` varchar(50) NOT NULL DEFAULT 'draft',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admissions_ip_no_unique` (`ip_no`),
  CONSTRAINT `admissions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=45 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `admissions` (`id`, `patient_name`, `uhid`, `ip_no`, `format`, `surgery_type`, `diagnosis`, `consultant`, `procedure_note`, `discharge_advice`, `blood_loss_ml`, `admission_at`, `created_by`, `status`, `created_at`, `updated_at`) VALUES
(40, 'MRS. O\\'BRIEN', 'UHID-MY-40', 'IP-MY-40', 'general', 'medical', 'ACUTE FEVER,Observation (Stage 1)', 'DR.K.AMBIKA M.S (O&G)', 'Line 1\\nLine 2 \\\\ C:\\\\path\\nIt''s stable', 'ஸ்டெண்ட் குறிப்பு: Review after 7 days', NULL, '2026-12-19 10:00:00', 5, 'draft', '2026-12-19 10:00:00', '2026-12-19 10:00:00'),
(44, 'MR. SECOND PROD ROW', 'UHID-MY-44', 'IP-MY-44', 'general', 'other', 'RENAL CALCULUS', 'DR.N.JAYAPRAKASH', 'Uneventful', 'Review in OPD', 25.50, '2026-12-20 08:30:00', 1, 'draft', '2026-12-20 08:30:00', '2026-12-20 08:30:00');

SET FOREIGN_KEY_CHECKS=1;
SQL;

        $zipPath = $this->createProtectedZipFixture($mysqlSql, 'guru_hospital_db_mysql_2026-12-20_19-51-42.zip', 'guru_hospital_db_mysql.sql.gz', 'MysqlPass#2026');

        $response = $this->actingAs($this->admin)->post(route('backups.restore.upload'), [
            'backup_file' => new UploadedFile($zipPath, 'guru_hospital_db_mysql_2026-12-20_19-51-42.zip', 'application/zip', null, true),
            'archive_password' => 'MysqlPass#2026',
            'admin_password' => 'Secret123!',
            'confirm_text' => 'RESTORE',
        ]);

        $response->assertRedirect(route('backups.restore.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($msg) => str_contains((string) $msg, 'MySQL backup converted to SQLite') && str_contains((string) $msg, '4 row(s)'));

        $this->assertDatabaseMissing('admissions', ['uhid' => 'UHID-LOCAL-OLD']);
        $this->assertDatabaseHas('users', ['email' => 'prod.doc@guruhospital.local', 'id' => 5]);

        $restored = Admission::where('ip_no', 'IP-MY-40')->first();
        $this->assertNotNull($restored);
        $this->assertSame(40, $restored->id);
        $this->assertSame("MRS. O'BRIEN", $restored->patient_name);
        $this->assertSame('ACUTE FEVER,Observation (Stage 1)', $restored->diagnosis);
        $this->assertSame('DR.K.AMBIKA M.S (O&G)', $restored->consultant);
        $this->assertSame("Line 1\nLine 2 \\ C:\\path\nIt's stable", $restored->procedure_note);
        $this->assertSame('ஸ்டெண்ட் குறிப்பு: Review after 7 days', $restored->discharge_advice);
        $this->assertNull($restored->blood_loss_ml);

        // Next insert must succeed cleanly without colliding with restored IDs (sequence sync)
        $afterRestore = Admission::create([
            'patient_name' => 'AFTER MYSQL RESTORE',
            'uhid' => 'UHID-AFTER-MY',
            'ip_no' => 'IP-AFTER-MY',
            'format' => 'general',
            'surgery_type' => 'medical',
            'diagnosis' => 'Post Restore Check',
            'admission_at' => '2026-12-20 12:00:00',
            'created_by' => 1,
            'status' => 'draft',
        ]);
        $this->assertGreaterThan(44, $afterRestore->id);
    }

    public function test_super_admin_can_restore_mysqldump_without_column_lists_into_sqlite(): void
    {
        File::ensureDirectoryExists($this->testBackupDir);

        $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
        $infoStmt = $pdo->query('PRAGMA table_info("admissions")');
        $sqliteCols = array_column($infoStmt->fetchAll(\PDO::FETCH_ASSOC), 'name');

        $createColDefs = implode(",\n  ", array_map(fn (string $c) => "`{$c}` text DEFAULT NULL", $sqliteCols));
        $rowValues = [];
        foreach ($sqliteCols as $col) {
            $rowValues[] = match ($col) {
                'id' => '73',
                'patient_name' => "'MRS. SUBASHINI'",
                'uhid' => "'2022/2341'",
                'ip_no' => "'2026/971'",
                'format' => "'general'",
                'surgery_type' => "'medical'",
                'diagnosis' => "'MEDICAL CASE TEST'",
                'status' => "'generated'",
                'created_by' => (string) $this->admin->id,
                'admission_at' => "'2026-12-12 09:00:00'",
                default => 'NULL',
            };
        }
        $valuesStr = implode(', ', $rowValues);

        $mysqldumpSql = <<<SQL
/*M!999999\- enable the sandbox mode */
-- MariaDB dump 10.19  Distrib 10.11.8-MariaDB
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
LOCK TABLES `admissions` WRITE;
DROP TABLE IF EXISTS `admissions`;
CREATE TABLE `admissions` (
  {$createColDefs},
  PRIMARY KEY (`id`),
  UNIQUE KEY `admissions_ip_no_unique` (`ip_no`)
) ENGINE=InnoDB AUTO_INCREMENT=74 DEFAULT CHARSET=utf8mb4;
INSERT INTO `admissions` VALUES ({$valuesStr});
UNLOCK TABLES;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
SQL;

        $zipPath = $this->createProtectedZipFixture($mysqldumpSql, 'prod_mysqldump.zip', 'prod_mysqldump.sql', 'DumpSecret#1');

        $response = $this->actingAs($this->admin)->post(route('backups.restore.upload'), [
            'backup_file' => new UploadedFile($zipPath, 'prod_mysqldump.zip', 'application/zip', null, true),
            'archive_password' => 'DumpSecret#1',
            'admin_password' => 'Secret123!',
            'confirm_text' => 'RESTORE',
        ]);

        $response->assertRedirect(route('backups.restore.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('admissions', [
            'id' => 73,
            'patient_name' => 'MRS. SUBASHINI',
            'uhid' => '2022/2341',
            'ip_no' => '2026/971',
            'surgery_type' => 'medical',
        ]);

        // Verify dialect detector differentiates SQLite vs MySQL dumps accurately
        $converter = new \App\Services\MySqlDumpToSqliteConverter();
        $this->assertTrue($converter->isMySqlDump($mysqldumpSql));
        $this->assertFalse($converter->isSqliteDump($mysqldumpSql));
        $this->assertTrue($converter->isSqliteDump("-- Guru Hospital Database Backup (SQLite PDO)\nPRAGMA foreign_keys=OFF;"));
    }

    public function test_mysql_backup_with_missing_non_empty_table_fails_safely_without_wiping_sqlite(): void
    {
        File::ensureDirectoryExists($this->testBackupDir);

        $existing = Admission::create([
            'patient_name' => 'SAFE EXISTING PATIENT',
            'uhid' => 'UHID-SAFE-99',
            'ip_no' => 'IP-SAFE-99',
            'format' => 'general',
            'surgery_type' => 'medical',
            'diagnosis' => 'Keep Intact',
            'admission_at' => now(),
            'created_by' => $this->admin->id,
            'status' => 'draft',
        ]);

        $mysqlSql = <<<SQL
-- Guru Hospital Database Backup (MySQL PDO)
SET FOREIGN_KEY_CHECKS=0;
CREATE TABLE `non_existent_prod_table` (`id` bigint unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (`id`)) ENGINE=InnoDB;
INSERT INTO `non_existent_prod_table` (`id`) VALUES (1);
SQL;

        $zipPath = $this->createProtectedZipFixture($mysqlSql, 'missing_table_mysql.zip', 'dump.sql', 'Missing#123');

        $response = $this->actingAs($this->admin)->post(route('backups.restore.upload'), [
            'backup_file' => new UploadedFile($zipPath, 'missing_table_mysql.zip', 'application/zip', null, true),
            'archive_password' => 'Missing#123',
            'admin_password' => 'Secret123!',
            'confirm_text' => 'RESTORE',
        ]);

        $response->assertSessionHasErrors('backup_file');
        $this->assertStringContainsString('non_existent_prod_table', (string) session('errors')->first('backup_file'));
        $this->assertDatabaseHas('admissions', ['id' => $existing->id, 'patient_name' => 'SAFE EXISTING PATIENT']);
        $this->assertSame(0, DatabaseBackup::where('trigger_type', 'pre_restore')->count());
    }

    private function createProtectedZipFixture(string $sql, string $zipFileName, string $innerEntryName, string $password): string
    {
        $zipPath = $this->testBackupDir.DIRECTORY_SEPARATOR.$zipFileName;
        $payload = str_ends_with(strtolower($innerEntryName), '.gz') ? (string) gzencode($sql, 6) : $sql;

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $this->assertTrue($zip->addFromString($innerEntryName, $payload));
        $zip->setEncryptionName($innerEntryName, ZipArchive::EM_AES_256, $password);
        $zip->close();

        return $zipPath;
    }

    private function configureSmtp(): void
    {
        $emailSetting = EmailSecuritySetting::current();
        $emailSetting->smtp_host = 'smtp.example.org';
        $emailSetting->smtp_port = 587;
        $emailSetting->smtp_encryption = 'tls';
        $emailSetting->smtp_username = 'mailer@guruhospital.org';
        $emailSetting->setSmtpPassword('smtp-secret');
        $emailSetting->from_address = 'backups@guruhospital.org';
        $emailSetting->from_name = 'Guru Hospital Backups';
        $emailSetting->save();
    }
}
