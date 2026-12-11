<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CardValidationScanService
{
    private function cacheKey(string $deviceId): string
    {
        return 'card_validation_scan:' . strtoupper($deviceId);
    }

    public function append(string $deviceId, string $uid, string $status, ?array $student): array
    {
        $scan = [
            'id' => (string) Str::uuid(),
            'time' => now()->timestamp,
            'rfid_uid' => strtoupper($uid),
            'device_id' => strtoupper($deviceId),
            'status' => $status,
            'student' => $student,
        ];

        Cache::put($this->cacheKey($deviceId), $scan, now()->addMinutes(10));

        return $scan;
    }

    public function latest(string $deviceId): ?array
    {
        $scan = Cache::get($this->cacheKey($deviceId));

        return is_array($scan) ? $scan : null;
    }
}
