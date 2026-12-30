<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\DocumentRevision;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

class DocumentPackPdfService
{
    public const TYPE_DISCHARGE_SUMMARY = 'discharge_summary';
    public const TYPE_DISCHARGE_SUMMARY_A4 = 'discharge_summary_a4';
    public const TYPE_OPERATION_NOTES = 'operation_notes';
    public const TYPE_MRD_FORM = 'mrd_form';
    public const TYPE_PACK = 'pack';

    /**
     * Resolves normalized document type and metadata.
     */
    public function resolveDocumentMetadata(string $type, Admission $admission): array
    {
        $type = strtolower(trim($type));
        $safeIp = preg_replace('/[^A-Za-z0-9_\-]/', '_', $admission->ip_no);
        $safeUhid = preg_replace('/[^A-Za-z0-9_\-]/', '_', $admission->uhid ?: 'UHID');
        $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', trim($admission->patient_name ?: 'Patient'));
        $safeName = preg_replace('/_+/', '_', $safeName);
        $safeName = trim($safeName, '_');

        $opType = $admission->procedure_name ?: ($admission->procedure_done ?: ($admission->surgery_type ?: 'Operation'));
        $safeOpType = preg_replace('/[^A-Za-z0-9_\-]/', '_', trim($opType));
        $safeOpType = preg_replace('/_+/', '_', $safeOpType);
        $safeOpType = trim($safeOpType, '_');
        if (strlen($safeOpType) > 60) {
            $safeOpType = substr($safeOpType, 0, 60);
            $safeOpType = trim($safeOpType, '_');
        }

        if (in_array($type, [
            'discharge_summary_a4',
            'discharge-summary-a4',
            'digital_discharge_summary',
            'a4_discharge_summary',
            'discharge_summary',
            'discharge-summary',
            'discharge',
            'summary',
            '1',
        ], true)) {
            $dsTitle = $admission->isDischargeAtRequest()
                ? 'Discharge Summary - At Request'
                : ($admission->isCancelled() ? 'Discharge Summary - Cancelled' : 'Discharge Summary');

            return [
                'type' => self::TYPE_DISCHARGE_SUMMARY_A4,
                'view' => 'pdf.discharge-summary-a4',
                'title' => $dsTitle,
                'fileName' => "{$safeUhid}_{$safeName}_Discharge_Summary.pdf",
                'headerTitle' => "GURU HOSPITAL — {$dsTitle} (IP: {$admission->ip_no})",
            ];
        }

        if (in_array($type, ['operation_notes', 'operation-notes', 'operation', 'ot', 'ot_notes', '2'], true)) {
            return [
                'type' => self::TYPE_OPERATION_NOTES,
                'view' => 'pdf.operation-notes',
                'title' => 'Operation Theatre Notes',
                'fileName' => "{$safeUhid}_{$safeName}_{$safeOpType}.pdf",
                'headerTitle' => "GURU HOSPITAL — Operation Theatre Notes (IP: {$admission->ip_no})",
            ];
        }

        if (in_array($type, ['mrd_form', 'mrd-form', 'mrd', 'archive', '3'], true)) {
            return [
                'type' => self::TYPE_MRD_FORM,
                'view' => 'pdf.mrd-form',
                'title' => 'MRD Inpatient Form',
                'fileName' => "Guru_Hospital_MRD_Form_{$safeIp}.pdf",
                'headerTitle' => "GURU HOSPITAL — MRD Inpatient Form (IP: {$admission->ip_no})",
            ];
        }

        return [
            'type' => self::TYPE_PACK,
            'view' => 'pdf.pack',
            'title' => 'Complete Document Dossier Pack',
            'fileName' => "Guru_Hospital_Discharge_Pack_{$safeIp}.pdf",
            'headerTitle' => "GURU HOSPITAL — Confidential Medical Record (IP: {$admission->ip_no})",
        ];
    }

    /**
     * Generates and returns a downloadable/streamable PDF response for the admission document.
     * Strictly uses Playwright + Chromium for high-fidelity A4 rendering.
     */
    public function download(Admission $admission, string $type = 'pack', bool $asAttachment = true): Response
    {
        $admission->loadMissing(['newborns', 'creator', 'approver']);
        $meta = $this->resolveDocumentMetadata($type, $admission);

        $fileName = $meta['fileName'];
        $storagePath = 'documents/' . date('Y/m') . "/{$admission->id}_" . date('His') . '_' . bin2hex(random_bytes(3)) . "_{$fileName}";

        $output = $this->generateWithPlaywright($admission, $type);

        // Store privately in storage
        Storage::disk('local')->put($storagePath, $output);

        // Update admission status to generated if it was approved
        $user = Auth::user();
        $userName = $user ? $user->name : 'Clinical System';
        $userId = $user ? $user->id : ($admission->approved_by ?? $admission->created_by);

        if ($admission->status === 'approved') {
            $admission->update([
                'status' => 'generated',
                'approved_at' => $admission->approved_at ?? now(),
            ]);

            // Record in Document Revisions
            $revisionCount = $admission->revisions()->count();
            DocumentRevision::create([
                'admission_id' => $admission->id,
                'revision_number' => $revisionCount + 1,
                'snapshot_data' => $admission->toArray(),
                'pdf_storage_path' => $storagePath,
                'approved_by' => $admission->approved_by ?? $userId,
                'approved_at' => $admission->approved_at ?? now(),
                'created_at' => now(),
            ]);

            AuditService::log(
                'document.generated',
                'Admission',
                $admission->id,
                "Final approved {$meta['title']} generated with Playwright Chromium and saved ({$fileName}) by {$userName}"
            );
        } else {
            // Document reprint
            AuditService::log(
                'document.reprinted',
                'Admission',
                $admission->id,
                "{$meta['title']} reprinted with Playwright Chromium by {$userName}"
            );
        }

        $disposition = $asAttachment ? 'attachment' : 'inline';

        return response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$fileName}\"",
            'Content-Length' => strlen($output),
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * Renders hospital document PDFs strictly using Playwright + Chromium.
     *
     * @throws RuntimeException When Playwright + Chromium fails to generate a valid PDF.
     */
    public function generateWithPlaywright(Admission $admission, string $type = 'pack'): string
    {
        $meta = $this->resolveDocumentMetadata($type, $admission);
        $html = view($meta['view'], compact('admission'))->render();

        return $this->renderHtmlWithPlaywright($html, $meta['type'], $meta['headerTitle'], 'pdf');
    }

    /**
     * Renders an HTML report document into a complete full-page PNG image via Playwright Chromium.
     */
    public function generateReportImageWithPlaywright(string $html, string $title = 'GURU HOSPITAL — Day Report'): string
    {
        return $this->renderHtmlWithPlaywright($html, 'report_image', $title, 'png', 90);
    }

    /**
     * Renders an HTML document into an A4 Portrait PDF via Playwright Chromium.
     */
    public function generatePortraitPdfWithPlaywright(string $html, string $title = 'GURU HOSPITAL — Document'): string
    {
        return $this->renderHtmlWithPlaywright($html, 'recruitment_pdf', $title, 'pdf', 90);
    }

    /**
     * Renders an HTML report document into an A4 Landscape PDF via Playwright Chromium.
     */
    public function generateReportPdfWithPlaywright(string $html, string $title = 'GURU HOSPITAL — Day Report'): string
    {
        return $this->renderHtmlWithPlaywright($html, 'report_pdf', $title, 'pdf', 90);
    }

    private function renderHtmlWithPlaywright(
        string $html,
        string $type,
        string $headerTitle,
        string $extension = 'pdf',
        int $timeout = 60
    ): string {
        $tempDir = storage_path('app/temp_pdf');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        $uniqueId = uniqid($extension.'_', true);
        $tempHtml = "{$tempDir}/{$uniqueId}.html";
        $tempOutput = "{$tempDir}/{$uniqueId}.{$extension}";

        file_put_contents($tempHtml, $html);

        try {
            $scriptPath = resource_path('scripts/generate-pdf.js');
            $nodeBinary = $this->resolveNodeBinary();
            $env = $this->buildPlaywrightEnv();

            $process = new Process([
                $nodeBinary,
                $scriptPath,
                '--input', $tempHtml,
                '--output', $tempOutput,
                '--title', $headerTitle,
                '--type', $type,
            ], base_path(), $env);

            $process->setTimeout($timeout);
            $process->run();

            if ($process->isSuccessful() && file_exists($tempOutput) && filesize($tempOutput) > 0) {
                return (string) file_get_contents($tempOutput);
            }

            $errorDetail = trim($process->getErrorOutput() ?: $process->getOutput());
            Log::error('Playwright Chromium render process failed', [
                'type' => $type,
                'extension' => $extension,
                'exit_code' => $process->getExitCode(),
                'error' => $errorDetail,
            ]);

            throw new RuntimeException(
                'Chromium + Playwright rendering failed' . ($errorDetail ? ": {$errorDetail}" : '.')
            );
        } catch (RuntimeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Playwright Chromium exception: ' . $e->getMessage());
            throw new RuntimeException('Chromium + Playwright rendering error: ' . $e->getMessage(), 0, $e);
        } finally {
            @unlink($tempHtml);
            if (file_exists($tempOutput)) {
                @unlink($tempOutput);
            }
        }
    }

    private function resolveNodeBinary(): string
    {
        $configured = getenv('NODE_BINARY') ?: ($_ENV['NODE_BINARY'] ?? $_SERVER['NODE_BINARY'] ?? '');
        if ($configured !== '') {
            if (!is_file($configured)) {
                throw new RuntimeException("Configured NODE_BINARY does not exist: {$configured}");
            }
            return $configured;
        }

        $candidates = PHP_OS_FAMILY === 'Windows'
            ? [
                'C:\\Program Files\\nodejs\\node.exe',
                'C:\\Program Files (x86)\\nodejs\\node.exe',
            ]
            : [
                '/usr/local/bin/node',
                '/usr/bin/node',
            ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return 'node';
    }

    private function buildPlaywrightEnv(): array
    {
        $allow = [
            'PATH',
            'HOME',
            'USERPROFILE',
            'LOCALAPPDATA',
            'APPDATA',
            'SystemRoot',
            'SYSTEMDRIVE',
            'WINDIR',
            'TEMP',
            'TMP',
            'TMPDIR',
            'PLAYWRIGHT_BROWSERS_PATH',
            'PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD',
            'NODE_PATH',
            'CHROME_PATH',
            'LANG',
            'LC_ALL',
            'TZ',
        ];

        $env = [];
        foreach ($allow as $key) {
            $val = getenv($key);
            if ($val !== false && $val !== '') {
                $env[$key] = $val;
            } elseif (isset($_SERVER[$key]) && is_string($_SERVER[$key]) && $_SERVER[$key] !== '') {
                $env[$key] = $_SERVER[$key];
            }
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $userProfile = $env['USERPROFILE'] ?? 'C:\\Users\\Admin';
            $env['SystemRoot'] = $env['SystemRoot'] ?? 'C:\\Windows';
            $env['USERPROFILE'] = $userProfile;
            $env['LOCALAPPDATA'] = $env['LOCALAPPDATA'] ?? ($userProfile . '\\AppData\\Local');
            $env['APPDATA'] = $env['APPDATA'] ?? ($userProfile . '\\AppData\\Roaming');
            $env['PATH'] = $env['PATH'] ?? 'C:\\Windows\\system32;C:\\Program Files\\nodejs';
            $env['TEMP'] = sys_get_temp_dir();
            $env['TMP'] = sys_get_temp_dir();
            return $env;
        }

        $pathParts = array_filter(explode(':', $env['PATH'] ?? ''));
        foreach (['/usr/local/bin', '/usr/bin', '/bin'] as $stdDir) {
            if (!in_array($stdDir, $pathParts, true)) {
                $pathParts[] = $stdDir;
            }
        }
        $env['PATH'] = implode(':', $pathParts);
        $env['HOME'] = $env['HOME'] ?? '/tmp';
        $env['TMPDIR'] = sys_get_temp_dir();

        return $env;
    }
}
