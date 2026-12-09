<?php

namespace App\Services\Wa;

use App\Contracts\WaGatewayInterface;
use App\Contracts\WaGatewayManagementInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class LegacyBaileysDriver implements WaGatewayInterface, WaGatewayManagementInterface
{
    private function baseUrl(): string
    {
        return rtrim((string) config('services.wa.legacy.url', 'http://wa-gateway:3001'), '/');
    }

    public function kirimTeks(string $tujuan, string $pesan): bool
    {
        if (blank($tujuan) || blank($pesan)) {
            return false;
        }

        try {
            $response = Http::timeout(10)->post($this->baseUrl().'/send', [
                'to' => $tujuan,
                'message' => $pesan,
            ]);

            if (! $response->successful() || ! $response->json('success')) {
                Log::warning('[WA][Legacy] Pengiriman teks gagal', ['status' => $response->status()]);

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            Log::error('[WA][Legacy] Request teks gagal', ['exception' => $exception::class]);

            return false;
        }
    }

    public function kirimFoto(string $tujuan, string $caption, string $pathFoto): bool
    {
        if (blank($tujuan) || ! Storage::disk('foto')->exists($pathFoto)) {
            return false;
        }

        try {
            $response = Http::timeout(60)->post($this->baseUrl().'/send-image', [
                'to' => $tujuan,
                'caption' => $caption,
                'image_base64' => base64_encode(Storage::disk('foto')->get($pathFoto)),
            ]);

            if (! $response->successful() || ! $response->json('success')) {
                Log::warning('[WA][Legacy] Pengiriman foto gagal', ['status' => $response->status()]);

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            Log::error('[WA][Legacy] Request foto gagal', ['exception' => $exception::class]);

            return false;
        }
    }

    public function statusKoneksi(): array
    {
        try {
            $response = Http::timeout(5)->get($this->baseUrl().'/status');

            if ($response->successful()) {
                return [
                    'online' => true,
                    'connected' => (bool) ($response->json('connected') ?? false),
                    'qr' => (bool) ($response->json('qr') ?? false),
                    'state' => (bool) ($response->json('connected') ?? false) ? 'open' : 'close',
                ];
            }
        } catch (Throwable) {
        }

        return ['online' => false, 'connected' => false, 'qr' => false, 'state' => 'offline'];
    }

    public function setup(): array
    {
        return [
            'success' => false,
            'message' => 'wa:setup hanya berlaku untuk driver Evolution. Atur WA_DRIVER=evolution.',
        ];
    }

    public function pairing(): array
    {
        $publicUrl = config('services.wa.legacy.public_url');
        if (blank($publicUrl)) {
            $publicUrl = 'http://'.request()->getHost().':3001';
        }

        return [
            'success' => false,
            'connected' => false,
            'qr' => false,
            'url' => $publicUrl,
            'message' => 'QR Baileys tersedia pada halaman gateway lama.',
        ];
    }

    public function disconnect(): array
    {
        try {
            $response = Http::timeout(10)->post($this->baseUrl().'/logout');

            return $response->json() ?? ['success' => $response->successful()];
        } catch (Throwable $exception) {
            return ['success' => false, 'message' => 'Gateway Baileys tidak dapat dijangkau.'];
        }
    }
}
