<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('admissions', 'post_operative_diagnosis')) {
            Schema::table('admissions', function (Blueprint $table) {
                $table->text('post_operative_diagnosis')->nullable()->after('postoperative_orders');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('admissions', 'post_operative_diagnosis')) {
            Schema::table('admissions', function (Blueprint $table) {
                $table->dropColumn('post_operative_diagnosis');
            });
        }
    }
};
