<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('category', 40)->default('custom')->index();
            $table->text('body');
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        DB::table('whatsapp_templates')->insert([
            [
                'name' => 'General Wellness Wishes',
                'slug' => 'general-wellness-wishes',
                'category' => 'greeting',
                'description' => 'Warm wellness greeting suitable for all patients.',
                'body' => "Warm greetings from *Guru Hospital*, {patient_name}! Wishing you and your family good health and speedy well-being. For any follow-up assistance, contact our reception.",
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Festival & Holiday Greetings',
                'slug' => 'festival-and-holiday-greetings',
                'category' => 'greeting',
                'description' => 'Seasonal wishes for Bulk Patient Broadcasts.',
                'body' => "Happy Festive Wishes from *Guru Hospital* to you and your loved ones, {patient_name}! May this auspicious season bring peace, joy, and blessed health to your entire family.",
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'OPD Review & Follow-Up',
                'slug' => 'opd-review-and-follow-up',
                'category' => 'follow_up_reminder',
                'description' => 'Polite clinical follow-up reminder with consultant & review advice.',
                'body' => "Dear *{patient_name}* (UHID: {uhid}), kindly remember your scheduled follow-up review with *{doctor}* at Guru Hospital.\nAdvice: {follow_up}\nPlease bring your previous discharge summary.",
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Discharge Welcome & Support',
                'slug' => 'discharge-welcome-and-support',
                'category' => 'discharge_intimation',
                'description' => 'Post-discharge care note for discharged patients & attenders.',
                'body' => "Dear *{patient_name}* (IP: {ip_no}), thank you for trusting *Guru Hospital* for your care under *{doctor}*.\nDiagnosis: {diagnosis}\nPlease follow your prescribed medicines strictly and visit us immediately for any emergency.",
                'is_active' => true,
                'sort_order' => 4,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_templates');
    }
};
