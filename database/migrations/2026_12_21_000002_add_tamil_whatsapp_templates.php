<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SLUGS = [
        'tamil-festival-greetings',
        'tamil-general-wellness',
        'tamil-follow-up-reminder',
        'tamil-discharge-care',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('whatsapp_templates')) {
            return;
        }

        $now = now();
        $templates = [
            [
                'slug' => 'tamil-festival-greetings',
                'name' => 'தமிழ் பண்டிகை வாழ்த்துக்கள் (Festival - Tamil)',
                'category' => 'greeting',
                'description' => 'Tamil festival wishes formatted with headline, italic body, and opt-out footer.',
                'body' => "*_🌾 குரு மருத்துவமனையின் இனிய பண்டிகை நல்வாழ்த்துக்கள்! 🌟_*\n\n_அன்பான {patient_name}, தங்களுக்கும் தங்கள் குடும்பத்தினருக்கும் இனிய பண்டிகை நல்வாழ்த்துக்கள்! இந்த நன்னாள் அமைதி, மகிழ்ச்சி மற்றும் பூரண ஆரோக்கியத்தைக் கொண்டு வர வாழ்த்துகிறோம்._\n\nநிறுத்த STOP என பதில் அனுப்பவும்",
                'is_active' => true,
                'sort_order' => 5,
            ],
            [
                'slug' => 'tamil-general-wellness',
                'name' => 'தமிழ் நல வாழ்த்துக்கள் (Wellness - Tamil)',
                'category' => 'greeting',
                'description' => 'Warm general wellness greeting in Tamil for all patients.',
                'body' => "*_குரு மருத்துவமனையின் அன்பான நல வாழ்த்துக்கள்!_*\n\nவணக்கம் {patient_name}! தாங்களும் தங்கள் குடும்பத்தினரும் பூரண நலமுடனும் மகிழ்ச்சியுடனும் இருக்க வாழ்த்துகிறோம். எந்தவொரு மருத்துவ உதவிக்கும் எங்கள் வரவேற்பறையைத் தொடர்பு கொள்ளவும்.",
                'is_active' => true,
                'sort_order' => 6,
            ],
            [
                'slug' => 'tamil-follow-up-reminder',
                'name' => 'தமிழ் மறுபரிசோதனை நினைவூட்டல் (Follow-Up - Tamil)',
                'category' => 'follow_up_reminder',
                'description' => 'Polite clinical follow-up reminder in Tamil with consultant and review advice.',
                'body' => "வணக்கம் *{patient_name}* (UHID: {uhid}),\n*குரு மருத்துவமனையில்* மருத்துவர் *{doctor}* அவர்களிடம் உங்கள் மறுபரிசோதனை (Follow-Up) நினைவூட்டல்.\nஅறிவுரை: {follow_up}\nமருத்துவமனைக்கு வரும்போது பழைய டிஸ்சார்ஜ் சுருக்கத்தைக் கொண்டு வரவும்.",
                'is_active' => true,
                'sort_order' => 7,
            ],
            [
                'slug' => 'tamil-discharge-care',
                'name' => 'தமிழ் டிஸ்சார்ஜ் பராமரிப்பு (Discharge - Tamil)',
                'category' => 'discharge_intimation',
                'description' => 'Post-discharge care note in Tamil for discharged patients and attenders.',
                'body' => "வணக்கம் *{patient_name}* (IP: {ip_no}),\n*குரு மருத்துவமனையில்* மருத்துவர் *{doctor}* அவர்களின் சிகிச்சையைத் தேர்ந்தெடுத்தமைக்கு நன்றி.\nநோயறிதல்: {diagnosis}\nமருத்துவர் பரிந்துரைத்த மருந்துகளைத் தவறாமல் எடுத்துக்கொள்ளவும். அவசர நிலை ஏற்பட்டால் உடனடியாக மருத்துவமனைக்கு வரவும்.",
                'is_active' => true,
                'sort_order' => 8,
            ],
        ];

        foreach ($templates as $tpl) {
            DB::table('whatsapp_templates')->updateOrInsert(
                ['slug' => $tpl['slug']],
                [
                    'name' => $tpl['name'],
                    'category' => $tpl['category'],
                    'description' => $tpl['description'],
                    'body' => $tpl['body'],
                    'is_active' => $tpl['is_active'],
                    'sort_order' => $tpl['sort_order'],
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('whatsapp_templates')) {
            return;
        }

        DB::table('whatsapp_templates')->whereIn('slug', self::SLUGS)->delete();
    }
};
