<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_welfare_monthly_reports', function (Blueprint $table) {
            $table->id();
            $table->string('report_month', 7)->unique(); // YYYY-MM
            $table->string('institution_name', 180)->nullable();
            $table->json('overrides')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_welfare_monthly_reports');
    }
};
