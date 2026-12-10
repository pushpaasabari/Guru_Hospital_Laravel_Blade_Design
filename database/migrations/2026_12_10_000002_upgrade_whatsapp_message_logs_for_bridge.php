<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_message_logs', function (Blueprint $table) {
            $table->string('delivery_mode', 30)->default('bridge')->after('source');
            $table->string('status', 30)->default('sent')->after('delivery_mode');
            $table->string('wa_message_id', 120)->nullable()->after('status');
            $table->string('attachment_name', 255)->nullable()->after('wa_message_id');
            $table->string('error_message', 500)->nullable()->after('attachment_name');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_message_logs', function (Blueprint $table) {
            $table->dropColumn([
                'delivery_mode',
                'status',
                'wa_message_id',
                'attachment_name',
                'error_message',
            ]);
        });
    }
};
