<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DownloadsController extends Controller
{
    /**
     * Render the Administration Data Downloads & Exports hub.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!$user || (!$user->isAdmin() && !$user->canViewAuditLogs())) {
            abort(403, 'Unauthorized access to administration downloads.');
        }

        $totalAdmissions = Admission::count();
        $filledExamsCount = Admission::whereNotNull('examination')
            ->whereRaw("TRIM(examination) <> ''")
            ->count();
        $filledHistoryCount = Admission::whereNotNull('clinical_history')
            ->whereRaw("TRIM(clinical_history) <> ''")
            ->count();
        $filledOperativeCount = Admission::query()
            ->where(function ($q) {
                $q->whereRaw("TRIM(COALESCE(procedure_note, '')) <> ''")
                    ->orWhereRaw("TRIM(COALESCE(findings, '')) <> ''")
                    ->orWhereRaw("TRIM(COALESCE(incision, '')) <> ''");
            })
            ->count();
        $filledProcedureCount = Admission::query()
            ->where(function ($q) {
                $q->whereRaw("TRIM(COALESCE(procedure_done, '')) <> ''")
                    ->orWhereRaw("TRIM(COALESCE(procedure_name, '')) <> ''");
            })
            ->count();
        $generatedCount = Admission::where('status', 'generated')->count();

        $consultants = Admission::query()
            ->whereNotNull('consultant')
            ->whereRaw("TRIM(consultant) <> ''")
            ->distinct()
            ->orderBy('consultant')
            ->pluck('consultant')
            ->values();

        return Inertia::render('Downloads/Index', [
            'stats' => [
                'total_admissions' => $totalAdmissions,
                'filled_2_2_exams' => $filledExamsCount,
                'filled_2_1_history' => $filledHistoryCount,
                'filled_4_3_operative' => $filledOperativeCount,
                'filled_procedures' => $filledProcedureCount,
                'generated_count' => $generatedCount,
            ],
            'consultants' => $consultants,
        ]);
    }
}
