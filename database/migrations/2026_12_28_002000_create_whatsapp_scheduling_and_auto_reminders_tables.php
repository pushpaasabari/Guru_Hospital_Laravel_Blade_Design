<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('whatsapp_broadcasts', 'scheduled_at')) {
            Schema::table('whatsapp_broadcasts', function (Blueprint $table) {
                $table->timestamp('scheduled_at')->nullable()->after('status')->index();
            });
        }

        Schema::create('whatsapp_reminder_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(true);
            $table->string('send_time', 5)->default('09:00');
            $table->string('timezone', 60)->default('Asia/Kolkata');
            $table->boolean('send_review')->default(true);
            $table->boolean('send_suture_removal')->default(true);
            $table->boolean('send_stent_removal')->default(true);
            $table->unsignedInteger('delay_ms')->default(6000);
            $table->date('last_run_date')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->string('last_summary', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_reminder_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->string('reminder_type', 30);
            $table->date('scheduled_date');
            $table->string('phone_normalized', 25)->index();
            $table->string('status', 20)->default('sent')->index();
            $table->string('wa_message_id', 120)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['admission_id', 'reminder_type', 'scheduled_date'], 'wa_rem_adm_type_date_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_reminder_dispatches');
        Schema::dropIfExists('whatsapp_reminder_settings');

        if (Schema::hasColumn('whatsapp_broadcasts', 'scheduled_at')) {
            Schema::table('whatsapp_broadcasts', function (Blueprint $table) {
                $table->dropIndex(['scheduled_at']);
                $table->dropColumn('scheduled_at');
            });
        }
    }
};
