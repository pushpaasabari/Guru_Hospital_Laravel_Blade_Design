<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Services\DocumentPackPdfService;
use App\Services\FollowUpScheduleService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FollowUpScheduleController extends Controller
{
    public function __construct(
        protected FollowUpScheduleService $scheduleService
    ) {}

    /**
     * Render Follow-Up Schedule Calendar (Stent Removal, Review, Suture Removal)
     * or stream requested export format (PDF, Image, CSV).
     */
    public function index(Request $request, DocumentPackPdfService $pdfService): InertiaResponse|Response|StreamedResponse
    {
        $this->authorize('viewAny', Admission::class);

        $filters = $request->only(['view', 'month', 'week', 'type', 'doctor', 'surgery_type', 'search']);
        $calendar = $this->scheduleService->buildCalendarData($filters);

        $export = strtolower(trim((string) $request->input('export', '')));
        if (in_array($export, ['pdf', 'image', 'csv'], true)) {
            return $this->handleWeeklyExport($calendar, $export, $pdfService);
        }

        return Inertia::render('Schedules/Calendar', [
            'calendar' => $calendar,
        ]);
    }

    /**
     * Export the selected Week's Doctor-Wise Follow-Up Schedule as PDF, PNG Image, or CSV.
     */
    public function weeklyExport(Request $request, DocumentPackPdfService $pdfService): Response|StreamedResponse
    {
        $this->authorize('viewAny', Admission::class);

        $filters = $request->only(['view', 'month', 'week', 'type', 'doctor', 'surgery_type', 'search']);
        $filters['view'] = 'week';
        $calendar = $this->scheduleService->buildCalendarData($filters);

        $format = strtolower(trim((string) $request->input('format', $request->input('export', 'pdf'))));
        if (!in_array($format, ['pdf', 'image', 'csv'], true)) {
            $format = 'pdf';
        }

        return $this->handleWeeklyExport($calendar, $format, $pdfService);
    }

    protected function handleWeeklyExport(
        array $calendar,
        string $format,
        DocumentPackPdfService $pdfService
    ): Response|StreamedResponse {
        if ($format === 'csv') {
            return $this->exportWeeklyCsv($calendar);
        }

        $isPdf = $format === 'pdf';
        $ext = $isPdf ? 'pdf' : 'png';
        $contentType = $isPdf ? 'application/pdf' : 'image/png';

        $doctorSlug = !empty($calendar['filters']['doctor'])
            ? '_' . preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string) $calendar['filters']['doctor'])
            : '';
        $filename = "weekly_doctor_schedule_{$calendar['weekFilenameSlug']}{$doctorSlug}_" . date('Y-m-d_His') . ".{$ext}";

        $logoPath = public_path('images/guru-hospital-logo.png');
        $logoDataUri = is_file($logoPath)
            ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))
            : null;

        $html = view('pdf.weekly-schedule-doctor-wise', [
            'calendar' => $calendar,
            'doctorGroups' => $calendar['doctorGroups'],
            'weekDays' => $calendar['weekDays'],
            'weekSummary' => $calendar['weekSummary'],
            'logoDataUri' => $logoDataUri,
            'isPdf' => $isPdf,
        ])->render();

        $title = "GURU HOSPITAL — Weekly Doctor-Wise Schedule ({$calendar['weekLabel']})";
        $bytes = $isPdf
            ? $pdfService->generateReportPdfWithPlaywright($html, $title)
            : $pdfService->generateReportImageWithPlaywright($html, $title);

        return response($bytes, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Content-Length' => strlen($bytes),
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    protected function exportWeeklyCsv(array $calendar): StreamedResponse
    {
        $filename = "weekly_doctor_schedule_{$calendar['weekFilenameSlug']}_" . date('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($calendar) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Doctor Name',
                'Department',
                'Scheduled Date',
                'Day',
                'Schedule Type',
                'Date Basis',
                'Status Flag',
                'Patient Name',
                'Age / Sex',
                'UHID',
                'IP No',
                'MRD No',
                'Contact',
                'Attender',
                'Procedure / Surgery',
                'Diagnosis',
                'Discharge Date',
                'Follow-Up Note',
            ]);

            foreach ($calendar['doctorGroups'] as $group) {
                foreach ($group['events'] as $ev) {
                    $statusFlag = !empty($ev['is_overdue'])
                        ? 'Overdue'
                        : (!empty($ev['is_today']) ? 'Today' : 'Upcoming');

                    $attender = implode(' ', array_filter([
                        $ev['attender_name'] ?? '',
                        !empty($ev['attender_relation']) ? "({$ev['attender_relation']})" : '',
                    ]));

                    fputcsv($handle, [
                        $group['doctor_name'],
                        $group['department'] ?? '',
                        $ev['scheduled_date_display'],
                        $ev['day_full'],
                        $ev['type_label'],
                        $ev['source_note'] ?? '',
                        $statusFlag,
                        $ev['patient_name'],
                        implode(' / ', array_filter([$ev['age'] ? $ev['age'] . ' Yrs' : null, $ev['sex'] ?? null])),
                        $ev['uhid'],
                        $ev['ip_no'],
                        $ev['mrd_no'],
                        $ev['contact'] ?? '',
                        $attender,
                        $ev['procedure_done'] ?? '',
                        $ev['diagnosis'] ?? '',
                        $ev['discharge_at'] ?? '',
                        $ev['follow_up'] ?? '',
                    ]);
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
