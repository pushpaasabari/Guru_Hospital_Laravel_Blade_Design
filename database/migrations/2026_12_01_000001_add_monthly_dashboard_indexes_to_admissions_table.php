<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            if (!Schema::hasColumn('admissions', 'submitted_for_review_at')) {
                $table->dateTime('submitted_for_review_at')->nullable()->after('approved_at');
            }

            $table->index('submitted_for_review_at');
            $table->index('approved_at');
            $table->index('created_at');
            $table->index('updated_at');
            $table->index(['status', 'admission_at'], 'admissions_status_admission_at_idx');
            $table->index(['status', 'submitted_for_review_at'], 'admissions_status_submitted_at_idx');
            $table->index(['status', 'approved_at'], 'admissions_status_approved_at_idx');
            $table->index(['status', 'created_at'], 'admissions_status_created_at_idx');
        });

        Schema::table('document_approvals', function (Blueprint $table) {
            $table->index(['admission_id', 'action', 'created_at'], 'doc_approvals_adm_action_created_idx');
        });

        // Backfill submitted_for_review_at for historical admissions from approval history
        if (Schema::hasTable('document_approvals')) {
            $latestSubmissions = DB::table('document_approvals')
                ->where('action', 'submitted_for_review')
                ->selectRaw('admission_id, MAX(created_at) as submitted_at')
                ->groupBy('admission_id')
                ->get();

            foreach ($latestSubmissions as $row) {
                DB::table('admissions')
                    ->where('id', $row->admission_id)
                    ->whereNull('submitted_for_review_at')
                    ->update(['submitted_for_review_at' => $row->submitted_at]);
            }

            // Fallback for rows marked ready_for_review without an approval log row
            DB::table('admissions')
                ->where('status', 'ready_for_review')
                ->whereNull('submitted_for_review_at')
                ->update(['submitted_for_review_at' => DB::raw('COALESCE(updated_at, created_at)')]);
        }
    }

    public function down(): void
    {
        Schema::table('document_approvals', function (Blueprint $table) {
            $table->dropIndex('doc_approvals_adm_action_created_idx');
        });

        Schema::table('admissions', function (Blueprint $table) {
            $table->dropIndex('admissions_status_created_at_idx');
            $table->dropIndex('admissions_status_approved_at_idx');
            $table->dropIndex('admissions_status_submitted_at_idx');
            $table->dropIndex('admissions_status_admission_at_idx');
            $table->dropIndex(['updated_at']);
            $table->dropIndex(['created_at']);
            $table->dropIndex(['approved_at']);
            $table->dropIndex(['submitted_for_review_at']);

            if (Schema::hasColumn('admissions', 'submitted_for_review_at')) {
                $table->dropColumn('submitted_for_review_at');
            }
        });
    }
};
