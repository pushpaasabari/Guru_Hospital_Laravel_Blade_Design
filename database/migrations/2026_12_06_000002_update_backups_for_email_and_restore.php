<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('database_backup_settings', function (Blueprint $table) {
            $table->boolean('email_delivery_enabled')->default(true)->after('enabled');
            $table->text('email_recipients')->nullable()->after('schedule_timezone');
            $table->text('backup_password_encrypted')->nullable()->after('email_recipients');
            $table->string('password_hint', 120)->nullable()->after('backup_password_encrypted');
            $table->boolean('include_checksum_in_email')->default(true)->after('password_hint');
        });

        Schema::table('database_backups', function (Blueprint $table) {
            $table->string('archive_format', 24)->default('zip_aes256')->after('file_name');
            $table->boolean('is_password_protected')->default(true)->after('archive_format');
            $table->text('emailed_to')->nullable()->after('triggered_by');
            $table->timestamp('emailed_at')->nullable()->after('emailed_to');
            $table->timestamp('restored_at')->nullable()->after('local_deleted_at');
            $table->foreignId('restored_by')->nullable()->after('restored_at')->constrained('users')->nullOnDelete();
        });

        // Mark existing legacy .sql.gz records accurately
        DB::table('database_backups')
            ->where('file_name', 'like', '%.sql.gz')
            ->update([
                'archive_format' => 'sql_gz',
                'is_password_protected' => false,
            ]);
    }

    public function down(): void
    {
        Schema::table('database_backups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('restored_by');
            $table->dropColumn([
                'archive_format',
                'is_password_protected',
                'emailed_to',
                'emailed_at',
                'restored_at',
            ]);
        });

        Schema::table('database_backup_settings', function (Blueprint $table) {
            $table->dropColumn([
                'email_delivery_enabled',
                'email_recipients',
                'backup_password_encrypted',
                'password_hint',
                'include_checksum_in_email',
            ]);
        });
    }
};
