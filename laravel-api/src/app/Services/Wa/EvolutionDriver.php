<?php

namespace App\Services\Wa;

use App\Contracts\WaGatewayInterface;
use App\Contracts\WaGatewayManagementInterface;
use App\Support\WaPhoneNumber;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class EvolutionDriver implements WaGatewayInterface, WaGatewayManagementInterface
{
    public function kirimTeks(string $tujuan, string $pesan): bool
    {
        if (blank($tujuan) || blank($pesan)) {
            return false;
        }

        $response = $this->request('POST', $this->messageEndpoint('sendText'), [
            'number' => WaPhoneNumber::normalize($tujuan),
            'text' => $pesan,
        ]);

        return $this->messageAccepted($response, 'send_text');
    }

    public function kirimFoto(string $tujuan, string $caption, string $pathFoto): bool
    {
        if (blank($tujuan) || ! Storage::disk('foto')->exists($pathFoto)) {
            return false;
        }

        try {
            $image = Storage::disk('foto')->get($pathFoto);
        } catch (Throwable $exception) {
            Log::error('[WA][Evolution] Foto tidak dapat dibaca', ['exception' => $exception::class]);

            return false;
        }

        if (substr($image, 0, 2) !== "\xFF\xD8") {
            Log::error('[WA][Evolution] Foto antrean bukan JPEG', ['path' => $pathFoto]);

            return false;
        }

        $response = $this->request('POST', $this->messageEndpoint('sendMedia'), [
            'number' => WaPhoneNumber::normalize($tujuan),
            'mediatype' => 'image',
            'mimetype' => 'image/jpeg',
            'caption' => $caption,
            'fileName' => basename($pathFoto),
            'media' => base64_encode($image),
        ], 60);

        return $this->messageAccepted($response, 'send_media');
    }

    public function statusKoneksi(): array
    {
        $response = $this->request('GET', $this->instanceEndpoint('connectionState'), timeout: 8);

        if (! $response?->successful()) {
            return ['online' => false, 'connected' => false, 'qr' => false, 'state' => 'offline'];
        }

        $state = $response->json('instance.state');

        return [
            'online' => true,
            'connected' => $state === 'open',
            'qr' => false,
            'state' => is_string($state) ? $state : 'not_found',
        ];
    }

    public function setup(): array
    {
        $stateResponse = $this->request('GET', $this->instanceEndpoint('connectionState'), timeout: 8);

        if ($stateResponse === null) {
            return $this->failure('Evolution API tidak dapat dijangkau.');
        }

        if ($stateResponse->successful()) {
            $state = $stateResponse->json('instance.state');

            if (is_string($state) && $state !== '') {
                return $this->pairing();
            }
        } else {
            $apiMessage = $stateResponse->json('response.message', []);
            $apiMessage = is_array($apiMessage) ? implode(' ', $apiMessage) : (string) $apiMessage;
            $instanceDoesNotExist = $stateResponse->status() === 404
                && str_contains(strtolower($apiMessage), 'instance does not exist');

            if (! $instanceDoesNotExist) {
                return $this->failure('Evolution API gagal memeriksa instance.', $stateResponse->status());
            }
        }

        $apiKey = (string) config('services.wa.evolution.api_key');
        $response = $this->request('POST', '/instance/create', [
            'instanceName' => $this->instanceName(),
            'token' => $apiKey,
            'qrcode' => true,
            'integration' => 'WHATSAPP-BAILEYS',
        ], 20);

        if (! $response?->successful()) {
            return $this->failure('Evolution API gagal membuat instance.', $response?->status());
        }

        $qr = $response->json('qrcode');

        if (is_array($qr) && (! empty($qr['base64']) || ! empty($qr['code']))) {
            return [
                'success' => true,
                'connected' => false,
                'qr' => true,
                'qr_base64' => $qr['base64'] ?? null,
                'pairing_code' => $qr['pairingCode'] ?? null,
                'message' => 'Instance Evolution dibuat. Scan QR untuk menyambungkan WhatsApp.',
            ];
        }

        return $this->pairing();
    }

    public function pairing(): array
    {
        $response = $this->request('GET', $this->instanceEndpoint('connect'), timeout: 15);

        if (! $response?->successful()) {
            return $this->failure('QR belum tersedia dari Evolution API.', $response?->status());
        }

        $state = $response->json('instance.state');
        $qr = $response->json('qrcode');
        $qrBase64 = $response->json('base64') ?? (is_array($qr) ? ($qr['base64'] ?? null) : null);
        $pairingCode = $response->json('pairingCode') ?? (is_array($qr) ? ($qr['pairingCode'] ?? null) : null);

        if ($state === 'open' || $response->json('instance.status') === 'open') {
            return ['success' => true, 'connected' => true, 'qr' => false, 'message' => 'WhatsApp sudah terhubung.'];
        }

        if (! $qrBase64 && ! $pairingCode) {
            return $this->failure('Evolution API belum mengembalikan QR. Coba lagi beberapa saat.');
        }

        return [
            'success' => true,
            'connected' => false,
            'qr' => true,
            'qr_base64' => $qrBase64,
            'pairing_code' => $pairingCode,
            'message' => 'Buka WhatsApp di ponsel, pilih Perangkat tertaut, lalu scan QR ini.',
        ];
    }

    public function disconnect(): array
    {
        $response = $this->request('DELETE', $this->instanceEndpoint('logout'), timeout: 15);

        if (! $response?->successful()) {
            return $this->failure('Evolution API gagal memutuskan koneksi.', $response?->status());
        }

        return ['success' => true, 'message' => 'Sesi WhatsApp diputuskan. Instance tetap tersimpan.'];
    }

    private function messageEndpoint(string $action): string
    {
        return '/message/'.$action.'/'.rawurlencode($this->instanceName());
    }

    private function instanceEndpoint(string $action): string
    {
        return '/instance/'.$action.'/'.rawurlencode($this->instanceName());
    }

    private function instanceName(): string
    {
        return (string) config('services.wa.evolution.instance', 'absensi');
    }

    private function request(string $method, string $path, array $payload = [], int $timeout = 30): ?Response
    {
        $baseUrl = rtrim((string) config('services.wa.evolution.url'), '/');
        $apiKey = (string) config('services.wa.evolution.api_key');

        if ($baseUrl === '' || $apiKey === '') {
            Log::error('[WA][Evolution] Base URL atau API key belum dikonfigurasi.');

            return null;
        }

        try {
            $request = Http::baseUrl($baseUrl)
                ->acceptJson()
                ->withHeaders(['apikey' => $apiKey])
                ->timeout($timeout);

            return match (strtoupper($method)) {
                'GET' => $request->get($path),
                'DELETE' => $request->delete($path),
                default => $request->post($path, $payload),
            };
        } catch (Throwable $exception) {
            Log::error('[WA][Evolution] Request gateway gagal', [
                'operation' => $path,
                'exception' => $exception::class,
            ]);

            return null;
        }
    }

    private function messageAccepted(?Response $response, string $operation): bool
    {
        if ($response?->successful()) {
            return true;
        }

        Log::error('[WA][Evolution] Pengiriman ditolak gateway', [
            'operation' => $operation,
            'status' => $response?->status(),
        ]);

        return false;
    }

    private function failure(string $message, ?int $status = null): array
    {
        if ($status !== null) {
            Log::error('[WA][Evolution] Operasi instance gagal', ['status' => $status]);
        }

        return ['success' => false, 'connected' => false, 'qr' => false, 'message' => $message];
    }
}
