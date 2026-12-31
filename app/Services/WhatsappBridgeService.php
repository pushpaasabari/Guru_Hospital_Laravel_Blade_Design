<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class WhatsappBridgeService
{
    public function baseUrl(): string
    {
        return rtrim((string) config('services.whatsapp_bridge.url', 'http://127.0.0.1:3100'), '/');
    }

    public function sharedSecret(): string
    {
        $configured = (string) config('services.whatsapp_bridge.secret', '');
        if ($configured !== '') {
            return $configured;
        }

        return hash_hmac('sha256', 'guru-wa-bridge', (string) config('app.key'));
    }

    protected function client(int $timeoutSeconds = 6): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())
            ->timeout($timeoutSeconds)
            ->acceptJson()
            ->withToken($this->sharedSecret());
    }

    /**
     * @return array<string, mixed>
     */
    public function getStatus(): array
    {
        try {
            $res = $this->client(2)->get('/status');
            if ($res->successful() && is_array($res->json())) {
                return array_merge($res->json(), ['bridge_running' => true]);
            }

            return [
                'ok' => false,
                'bridge_running' => false,
                'status' => 'offline',
                'qr_data_url' => null,
                'connected_user' => null,
                'last_error' => 'Bridge returned HTTP ' . $res->status(),
                'chats_count' => 0,
            ];
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'bridge_running' => false,
                'status' => 'offline',
                'qr_data_url' => null,
                'connected_user' => null,
                'last_error' => 'WhatsApp linked-device daemon is currently offline.',
                'chats_count' => 0,
            ];
        }
    }

    public function ensureStarted(): bool
    {
        $current = $this->getStatus();
        if (!empty($current['bridge_running'])) {
            return true;
        }

        if (!config('services.whatsapp_bridge.auto_start', true) || app()->runningUnitTests()) {
            return false;
        }

        $scriptPath = base_path('resources' . DIRECTORY_SEPARATOR . 'whatsapp-bridge' . DIRECTORY_SEPARATOR . 'server.mjs');
        if (!is_file($scriptPath)) {
            return false;
        }

        $port = (int) config('services.whatsapp_bridge.port', 3100);
        $secret = $this->sharedSecret();

        if (PHP_OS_FAMILY === 'Windows') {
            $psCmd = sprintf(
                '$env:WHATSAPP_BRIDGE_PORT=%d; $env:WHATSAPP_BRIDGE_SECRET=%s; Start-Process -FilePath node -ArgumentList %s -WorkingDirectory %s -WindowStyle Hidden',
                $port,
                $this->quotePs($secret),
                $this->quotePs($scriptPath),
                $this->quotePs(base_path())
            );
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = @proc_open(
                ['powershell', '-NoProfile', '-ExecutionPolicy', 'Bypass', '-Command', $psCmd],
                $descriptors,
                $pipes,
                base_path()
            );
            if (is_resource($proc)) {
                foreach ($pipes as $pipe) {
                    @fclose($pipe);
                }
                @proc_close($proc);
            }
        } else {
            $cmd = sprintf(
                'WHATSAPP_BRIDGE_PORT=%d WHATSAPP_BRIDGE_SECRET=%s nohup node %s > /dev/null 2>&1 &',
                $port,
                escapeshellarg($secret),
                escapeshellarg($scriptPath)
            );
            @pclose(@popen($cmd, 'r'));
        }

        // Wait up to 6 seconds for Node + Baileys ESM cold start
        for ($i = 0; $i < 24; $i++) {
            usleep(250000);
            $check = $this->getStatus();
            if (!empty($check['bridge_running'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function connectAndGetQr(): array
    {
        if (!$this->ensureStarted()) {
            return [
                'ok' => false,
                'bridge_running' => false,
                'status' => 'offline',
                'qr_data_url' => null,
                'connected_user' => null,
                'last_error' => 'Could not start the Node WhatsApp bridge. Ensure Node.js is installed and on PATH or run "npm run whatsapp-bridge".',
                'chats_count' => 0,
            ];
        }

        try {
            $res = $this->client(10)->post('/connect');
            $data = $res->json();
            if ($res->successful() && is_array($data)) {
                return array_merge($data, ['bridge_running' => true]);
            }

            return [
                'ok' => false,
                'bridge_running' => true,
                'status' => 'error',
                'qr_data_url' => null,
                'connected_user' => null,
                'last_error' => (string) ($data['error'] ?? ('Failed to initialize QR connection (HTTP ' . $res->status() . ')')),
                'chats_count' => 0,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'bridge_running' => false,
                'status' => 'offline',
                'qr_data_url' => null,
                'connected_user' => null,
                'last_error' => $e->getMessage(),
                'chats_count' => 0,
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function logout(): array
    {
        try {
            $res = $this->client(8)->post('/logout');
            $data = $res->json();
            if ($res->successful() && is_array($data)) {
                return array_merge($data, ['bridge_running' => true]);
            }
        } catch (ConnectionException) {
            // Bridge offline
        }

        return [
            'ok' => true,
            'bridge_running' => false,
            'status' => 'logged_out',
            'qr_data_url' => null,
            'connected_user' => null,
            'last_error' => null,
            'chats_count' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function listGroups(): array
    {
        try {
            $res = $this->client(15)->get('/groups');
            $data = $res->json();
            if ($res->successful() && is_array($data)) {
                return array_merge($data, ['bridge_running' => true]);
            }

            return [
                'ok' => false,
                'bridge_running' => true,
                'groups' => [],
                'status' => (string) ($data['status'] ?? 'disconnected'),
                'error' => (string) ($data['error'] ?? ('Could not fetch WhatsApp groups (HTTP ' . $res->status() . ').')),
            ];
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'bridge_running' => false,
                'groups' => [],
                'status' => 'offline',
                'error' => 'WhatsApp linked-device bridge is offline. Connect QR first.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function listChats(?string $search = null): array
    {
        try {
            $res = $this->client(4)->get('/chats', array_filter([
                'search' => $search !== null && trim($search) !== '' ? trim($search) : null,
            ]));
            $data = $res->json();
            if ($res->successful() && is_array($data)) {
                return array_merge($data, ['bridge_running' => true]);
            }
        } catch (ConnectionException) {
            // Bridge offline
        }

        return [
            'ok' => false,
            'bridge_running' => false,
            'chats' => [],
            'status' => 'offline',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getMessages(?string $phone): array
    {
        if (trim((string) $phone) === '') {
            return ['ok' => true, 'messages' => [], 'phone' => ''];
        }

        try {
            $res = $this->client(4)->get('/messages', ['phone' => trim((string) $phone)]);
            $data = $res->json();
            if ($res->successful() && is_array($data)) {
                return array_merge($data, ['bridge_running' => true]);
            }
        } catch (ConnectionException) {
            // Bridge offline
        }

        return [
            'ok' => false,
            'bridge_running' => false,
            'messages' => [],
            'phone' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sendMessage(
        string $phoneNormalized,
        string $text,
        ?string $patientName = null,
        ?string $documentBase64 = null,
        ?string $filename = null,
        ?string $mimetype = null
    ): array {
        try {
            $payload = array_filter([
                'phone' => $phoneNormalized,
                'text' => $text,
                'patient_name' => $patientName,
                'document_base64' => $documentBase64,
                'filename' => $filename,
                'mimetype' => $mimetype,
            ], fn ($v) => $v !== null);

            $res = $this->client(25)->post('/send', $payload);
            $data = $res->json() ?? [];

            return [
                'ok' => $res->successful() && !empty($data['ok']),
                'http_status' => $res->status(),
                'message_id' => $data['message_id'] ?? null,
                'jid' => $data['jid'] ?? null,
                'error' => $data['error'] ?? (!$res->successful() ? 'Bridge failed with HTTP ' . $res->status() : null),
            ];
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'http_status' => 503,
                'bridge_offline' => true,
                'error' => 'WhatsApp linked-device bridge is offline. Open WhatsApp Web page and connect via QR code first.',
            ];
        }
    }

    private function quotePs(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }
}
