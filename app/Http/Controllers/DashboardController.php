<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $listing = Admission::buildDirectoryListing($request, 10, true);
        $listing['monthlySummary'] = fn () => Admission::buildMonthlyDashboardSummary(
            $request->input('month')
        );

        return Inertia::render('Dashboard', $listing);
    }

    /**
     * JSON endpoint for real-time directory search, filtering, sorting, and pagination without page reloads.
     */
    public function directory(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Admission::class);

        if ($request->boolean('all')) {
            return response()->json(Admission::buildDirectoryRowsPayload($request, true));
        }

        return response()->json(Admission::buildDirectoryListing($request, 10, true));
    }

    /**
     * JSON API endpoint returning calendar-month summary card counts for Dashboard.
     */
    public function summary(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Admission::class);

        $requestedMonth = $request->query('month');

        return response()->json(
            Admission::buildMonthlyDashboardSummary(
                is_string($requestedMonth) ? $requestedMonth : null
            )
        );
    }
}
