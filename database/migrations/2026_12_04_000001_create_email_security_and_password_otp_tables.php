<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'password_change_enabled')) {
                $table->boolean('password_change_enabled')->default(false)->after('is_active')->index();
            }
            if (!Schema::hasColumn('users', 'password_changed_at')) {
                $table->timestamp('password_changed_at')->nullable()->after('password_change_enabled');
            }
            if (!Schema::hasColumn('users', 'session_version')) {
                $table->unsignedInteger('session_version')->default(1)->after('password_changed_at');
            }
        });

        // Existing administrator accounts default to permitted once system password change is activated
        DB::table('users')
            ->where('role', 'administrator')
            ->update(['password_change_enabled' => true]);

        Schema::create('email_security_settings', function (Blueprint $table) {
            $table->id();
            $table->string('mailer', 30)->default('smtp');
            $table->string('smtp_host', 255)->nullable();
            $table->unsignedSmallInteger('smtp_port')->default(587);
            $table->string('smtp_encryption', 20)->default('tls');
            $table->string('smtp_username', 255)->nullable();
            $table->text('smtp_password_encrypted')->nullable();
            $table->string('from_address', 255)->nullable();
            $table->string('from_name', 150)->default('Guru Hospital');
            $table->string('reply_to_address', 255)->nullable();
            $table->boolean('allow_password_change')->default(false);
            $table->unsignedSmallInteger('otp_expiry_minutes')->default(10);
            $table->unsignedTinyInteger('otp_max_attempts')->default(5);
            $table->string('last_test_status', 30)->nullable();
            $table->text('last_test_message')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('password_change_otps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('email', 150);
            $table->string('otp_hash', 255);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'consumed_at', 'expires_at'], 'pwd_otp_user_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_change_otps');
        Schema::dropIfExists('email_security_settings');

        Schema::table('users', function (Blueprint $table) {
            foreach (['password_change_enabled', 'password_changed_at', 'session_version'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
