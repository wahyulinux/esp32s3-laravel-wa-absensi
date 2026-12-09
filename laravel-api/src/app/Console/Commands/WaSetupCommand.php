<?php

namespace App\Console\Commands;

use App\Services\WaService;
use Illuminate\Console\Command;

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
            $this->info('WhatsApp sudah terhubung.');

            return self::SUCCESS;
        }

        if (! empty($result['pairing_code'])) {
            $this->line('Kode pairing: '.$result['pairing_code']);
        }

        $this->info('Instance Evolution siap. Tampilkan QR di dashboard admin: '.rtrim((string) config('app.url'), '/').'/wa-gateway');

        return self::SUCCESS;
    }
}
