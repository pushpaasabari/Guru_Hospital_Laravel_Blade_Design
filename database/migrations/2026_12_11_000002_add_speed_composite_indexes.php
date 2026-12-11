<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admissions')) {
            Schema::table('admissions', function (Blueprint $table) {
                $table->index('procedure_at', 'admissions_procedure_at_idx');
                $table->index(['status', 'discharge_at'], 'admissions_status_discharge_idx');
                $table->index(['created_by', 'created_at'], 'admissions_created_by_idx');
            });
        }

        if (Schema::hasTable('whatsapp_message_logs')) {
            Schema::table('whatsapp_message_logs', function (Blueprint $table) {
                $table->index(['admission_id', 'created_at'], 'wa_logs_admission_created_idx');
                $table->index(['user_id', 'launched_at'], 'wa_logs_user_launched_idx');
            });
        }

        if (Schema::hasTable('chat_participants')) {
            Schema::table('chat_participants', function (Blueprint $table) {
                $table->index(['user_id', 'last_read_at'], 'chat_participants_user_read_idx');
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->index(['user_id', 'created_at'], 'audit_logs_user_created_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->dropIndex('audit_logs_user_created_idx');
            });
        }

        if (Schema::hasTable('chat_participants')) {
            Schema::table('chat_participants', function (Blueprint $table) {
                $table->dropIndex('chat_participants_user_read_idx');
            });
        }

        if (Schema::hasTable('whatsapp_message_logs')) {
            Schema::table('whatsapp_message_logs', function (Blueprint $table) {
                $table->dropIndex('wa_logs_admission_created_idx');
                $table->dropIndex('wa_logs_user_launched_idx');
            });
        }

        if (Schema::hasTable('admissions')) {
            Schema::table('admissions', function (Blueprint $table) {
                $table->dropIndex('admissions_procedure_at_idx');
                $table->dropIndex('admissions_status_discharge_idx');
                $table->dropIndex('admissions_created_by_idx');
            });
        }
    }
};
