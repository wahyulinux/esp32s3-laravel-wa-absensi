<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class DeviceScanModeService
{
    public const VALIDATION_TTL_SECONDS = 300;

    private function cacheKey(string $deviceId): string
    {
        return 'device_scan_mode:' . strtoupper($deviceId);
    }

    public function startValidation(string $deviceId): array
    {
        $expiresAt = now()->addSeconds(self::VALIDATION_TTL_SECONDS);
        $state = [
            'mode' => 'validation',
            'expires_at' => $expiresAt->timestamp,
            'acknowledged' => false,
        ];

        Cache::put($this->cacheKey($deviceId), $state, $expiresAt);

        return $state;
    }

    public function stopValidation(string $deviceId): void
    {
        $expiresAt = now()->addSeconds(self::VALIDATION_TTL_SECONDS);
        Cache::put($this->cacheKey($deviceId), [
            'mode' => 'attendance',
            'expires_at' => $expiresAt->timestamp,
            'acknowledged' => false,
        ], $expiresAt);
    }

    public function acknowledge(string $deviceId, string $reportedMode): bool
    {
        $state = $this->current($deviceId);
        if ($state['mode'] !== $reportedMode) {
            return false;
        }

        $expiresAt = $state['expires_at']
            ? now()->setTimestamp($state['expires_at'])
            : now()->addSeconds(self::VALIDATION_TTL_SECONDS);
        $state['acknowledged'] = true;
        Cache::put($this->cacheKey($deviceId), $state, $expiresAt);

        return true;
    }

    public function current(string $deviceId): array
    {
        $state = Cache::get($this->cacheKey($deviceId));

        if (! is_array($state) || ($state['expires_at'] ?? 0) <= now()->timestamp) {
            Cache::forget($this->cacheKey($deviceId));

            return ['mode' => 'attendance', 'expires_at' => null, 'acknowledged' => true];
        }

        return $state;
    }
}
