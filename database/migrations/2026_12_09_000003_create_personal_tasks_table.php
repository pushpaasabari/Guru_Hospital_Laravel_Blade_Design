<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('category', 60)->default('General');
            $table->string('priority', 20)->default('medium')->index();
            $table->string('status', 20)->default('todo')->index();
            $table->date('due_date')->nullable()->index();
            $table->string('due_time', 10)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'due_date'], 'personal_tasks_user_status_due_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_tasks');
    }
};
