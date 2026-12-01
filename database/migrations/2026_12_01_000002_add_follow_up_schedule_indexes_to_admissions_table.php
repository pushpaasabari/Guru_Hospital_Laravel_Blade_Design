<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            if (Schema::hasColumn('admissions', 'stent_removal_date')) {
                $table->index('stent_removal_date', 'admissions_stent_removal_date_idx');
            }
            if (Schema::hasColumn('admissions', 'suture_removal_date')) {
                $table->index('suture_removal_date', 'admissions_suture_removal_date_idx');
            }
            if (Schema::hasColumn('admissions', 'discharge_at')) {
                $table->index('discharge_at', 'admissions_discharge_at_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            $table->dropIndex('admissions_stent_removal_date_idx');
            $table->dropIndex('admissions_suture_removal_date_idx');
            $table->dropIndex('admissions_discharge_at_idx');
        });
    }
};
