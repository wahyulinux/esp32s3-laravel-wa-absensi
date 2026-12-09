<?php

namespace App\Jobs;

use App\Services\WaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class SendWaAbsensiJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(
        public string $nomor,
        public string $caption,
        public string $pathFoto,
    ) {}

    public function handle(WaService $wa): void
    {
        $minDelay = max(0, (int) config('services.wa_queue.min_delay_ms', 3000));
        $maxDelay = max($minDelay, (int) config('services.wa_queue.max_delay_ms', 8000));

        if ($maxDelay > 0) {
            usleep(random_int($minDelay, $maxDelay) * 1000);
        }

        if (! $wa->sendImage($this->nomor, $this->caption, $this->pathFoto)) {
            throw new RuntimeException('Gateway WhatsApp menolak pengiriman foto absensi.');
        }
    }

    public function backoff(): array
    {
        return [30, 120];
    }
}
