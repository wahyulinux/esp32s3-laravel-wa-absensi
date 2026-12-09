<?php

namespace App\Console\Commands;

use App\Services\WaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class WaSetupCommand extends Command
{
    protected $signature = 'wa:setup';

    protected $description = 'Buat atau sambungkan instance Evolution API dan tampilkan QR pairing';

    public function handle(WaService $wa): int
    {
        $result = $wa->setup();

        if (! ($result['success'] ?? false)) {
            $this->error($result['message'] ?? 'Setup WhatsApp gagal.');

            return self::FAILURE;
        }

        if ($result['connected'] ?? false) {
            Cache::forget('wa-gateway.pairing.latest');
            $this->info('WhatsApp sudah terhubung.');

            return self::SUCCESS;
        }

        if (! empty($result['pairing_code'])) {
            $this->line('Kode pairing: '.$result['pairing_code']);
        }

        if (! empty($result['qr_base64'])) {
            try {
                Cache::put('wa-gateway.pairing.latest', [
                    'success' => true,
                    'qr_base64' => $result['qr_base64'],
                    'pairing_code' => $result['pairing_code'] ?? null,
                    'message' => 'QR pairing dari wa:setup. QR akan kedaluwarsa; minta QR baru jika diperlukan.',
                ], now()->addMinute());
            } catch (Throwable) {
                $this->comment('QR tidak tersimpan sementara. Buka halaman koneksi dan pilih Tampilkan QR.');
            }
        }

        $this->info('Instance Evolution siap. Tampilkan QR di dashboard admin: '.rtrim((string) config('app.url'), '/').'/wa-gateway');

        return self::SUCCESS;
    }
}
