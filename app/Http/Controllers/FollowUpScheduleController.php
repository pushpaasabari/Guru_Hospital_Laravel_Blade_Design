<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Services\DocumentPackPdfService;
use App\Services\FollowUpScheduleService;
use App\Support\CsvSanitizer;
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

        $format = $this->resolveExportFormat($request);

        return $this->handleWeeklyExport($calendar, $format, $pdfService);
    }

    /**
     * Export a single selected day's Doctor-Wise Follow-Up Schedule as PDF, PNG Image, or CSV.
     */
    public function dailyExport(Request $request, DocumentPackPdfService $pdfService): Response|StreamedResponse
    {
        $this->authorize('viewAny', Admission::class);

        $filters = $request->only(['date', 'type', 'doctor', 'surgery_type', 'search']);
        $daily = $this->scheduleService->buildDailyScheduleData($filters);
        $format = $this->resolveExportFormat($request);

        $doctorSlug = !empty($daily['filters']['doctor'])
            ? '_' . preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string) $daily['filters']['doctor'])
            : '';

        if ($format === 'csv') {
            $filename = "daily_doctor_schedule_{$daily['dateFilenameSlug']}{$doctorSlug}_" . date('Y-m-d_His') . '.csv';
            return $this->exportScheduleCsv($daily['doctorGroups'], $filename);
        }

        $filenameBase = "daily_doctor_schedule_{$daily['dateFilenameSlug']}{$doctorSlug}";
        $title = "GURU HOSPITAL — One-Day Follow-Up Schedule ({$daily['dateLabel']})";

        return $this->streamPlaywrightSchedule(
            'pdf.daily-schedule-doctor-wise',
            [
                'daily' => $daily,
                'doctorGroups' => $daily['doctorGroups'],
                'summary' => $daily['summary'],
            ],
            $filenameBase,
            $title,
            $format,
            $pdfService
        );
    }

    protected function resolveExportFormat(Request $request): string
    {
        $format = strtolower(trim((string) $request->input('format', $request->input('export', 'pdf'))));
        return in_array($format, ['pdf', 'image', 'csv'], true) ? $format : 'pdf';
    }

    protected function handleWeeklyExport(
        array $calendar,
        string $format,
        DocumentPackPdfService $pdfService
    ): Response|StreamedResponse {
        $doctorSlug = !empty($calendar['filters']['doctor'])
            ? '_' . preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string) $calendar['filters']['doctor'])
            : '';

        if ($format === 'csv') {
            $filename = "weekly_doctor_schedule_{$calendar['weekFilenameSlug']}{$doctorSlug}_" . date('Y-m-d_His') . '.csv';
            return $this->exportScheduleCsv($calendar['doctorGroups'], $filename);
        }

        $filenameBase = "weekly_doctor_schedule_{$calendar['weekFilenameSlug']}{$doctorSlug}";
        $title = "GURU HOSPITAL — Weekly Doctor-Wise Schedule ({$calendar['weekLabel']})";

        return $this->streamPlaywrightSchedule(
            'pdf.weekly-schedule-doctor-wise',
            [
                'calendar' => $calendar,
                'doctorGroups' => $calendar['doctorGroups'],
                'weekDays' => $calendar['weekDays'],
                'weekSummary' => $calendar['weekSummary'],
            ],
            $filenameBase,
            $title,
            $format,
            $pdfService
        );
    }

    protected function streamPlaywrightSchedule(
        string $view,
        array $viewData,
        string $filenameBase,
        string $title,
        string $format,
        DocumentPackPdfService $pdfService
    ): Response {
        $isPdf = $format === 'pdf';
        $ext = $isPdf ? 'pdf' : 'png';
        $contentType = $isPdf ? 'application/pdf' : 'image/png';
        $filename = "{$filenameBase}_" . date('Y-m-d_His') . ".{$ext}";

        $logoPath = public_path('images/guru-hospital-logo.png');
        $logoDataUri = is_file($logoPath)
            ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))
            : null;

        $html = view($view, array_merge($viewData, [
            'logoDataUri' => $logoDataUri,
            'isPdf' => $isPdf,
        ]))->render();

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

    /**
     * Stream doctor-grouped schedule rows as UTF-8 CSV.
     *
     * @param  array<int, array<string, mixed>>  $doctorGroups
     */
    protected function exportScheduleCsv(array $doctorGroups, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($doctorGroups) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, CsvSanitizer::row([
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
            ]));

            foreach ($doctorGroups as $group) {
                foreach ($group['events'] as $ev) {
                    $statusFlag = !empty($ev['is_today']) ? 'Today' : 'Scheduled';

                    $attender = implode(' ', array_filter([
                        $ev['attender_name'] ?? '',
                        !empty($ev['attender_relation']) ? "({$ev['attender_relation']})" : '',
                    ]));

                    fputcsv($handle, CsvSanitizer::row([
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
                    ]));
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
