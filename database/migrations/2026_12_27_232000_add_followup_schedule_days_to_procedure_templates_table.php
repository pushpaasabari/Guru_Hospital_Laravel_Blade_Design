<?php

use App\Models\ProcedureTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procedure_templates', function (Blueprint $table) {
            $table->unsignedSmallInteger('follow_up_days')->nullable()->after('has_stent');
            $table->unsignedSmallInteger('review_days')->nullable()->after('follow_up_days');
            $table->unsignedSmallInteger('suture_removal_days')->nullable()->after('review_days');
            $table->unsignedSmallInteger('stent_removal_days')->nullable()->after('suture_removal_days');
        });

        Cache::forget(ProcedureTemplate::ACTIVE_CACHE_KEY);
    }

    public function down(): void
    {
        Schema::table('procedure_templates', function (Blueprint $table) {
            $table->dropColumn([
                'follow_up_days',
                'review_days',
                'suture_removal_days',
                'stent_removal_days',
            ]);
        });

        Cache::forget(ProcedureTemplate::ACTIVE_CACHE_KEY);
    }
};
