<?php

use App\Models\ProcedureTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procedure_templates', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->nullable()->unique();
            $table->string('category', 120)->index();
            $table->string('name', 180);
            $table->string('procedure_name', 255)->index();
            $table->string('procedure_done', 255)->nullable();
            $table->string('incision', 255)->nullable();
            $table->text('findings')->nullable();
            $table->string('complications', 255)->nullable();
            $table->string('specimen', 255)->nullable();
            $table->string('drain', 255)->nullable();
            $table->string('anesthesia_type', 160)->nullable();
            $table->boolean('has_stent')->default(false);
            $table->integer('blood_loss_ml')->nullable();
            $table->string('icd_code', 60)->nullable();
            $table->text('procedure_note');
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $rows = ProcedureTemplate::defaultCatalogRows();
        if (!empty($rows)) {
            DB::table('procedure_templates')->insert($rows);
            Cache::forget(ProcedureTemplate::ACTIVE_CACHE_KEY);
        }
    }

    public function down(): void
    {
        Cache::forget(ProcedureTemplate::ACTIVE_CACHE_KEY);
        Schema::dropIfExists('procedure_templates');
    }
};
