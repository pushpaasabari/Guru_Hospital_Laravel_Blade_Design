<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('clinical_staff', 'priority')) {
            Schema::table('clinical_staff', function (Blueprint $table) {
                $table->unsignedInteger('priority')->default(100)->after('is_active')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('clinical_staff', 'priority')) {
            Schema::table('clinical_staff', function (Blueprint $table) {
                $table->dropIndex(['priority']);
                $table->dropColumn('priority');
            });
        }
    }
};
