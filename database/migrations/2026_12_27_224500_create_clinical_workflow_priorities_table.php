<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('clinical_workflow_priorities')) {
            Schema::create('clinical_workflow_priorities', function (Blueprint $table) {
                $table->string('workflow', 50)->primary();
                $table->unsignedInteger('priority')->default(100)->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_workflow_priorities');
    }
};
