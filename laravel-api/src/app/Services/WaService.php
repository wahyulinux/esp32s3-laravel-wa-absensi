<?php

namespace App\Services;

use App\Contracts\WaGatewayInterface;
use App\Contracts\WaGatewayManagementInterface;

class WaService
{
    public function __construct(private WaGatewayInterface $gateway) {}

    public function send(string $to, string $message): bool
    {
        return $this->gateway->kirimTeks($to, $message);
    }

    public function sendImage(string $to, string $caption, string $storagePath): bool
    {
        return $this->gateway->kirimFoto($to, $caption, $storagePath);
    }

    public function status(): array
    {
        return [
            ...$this->gateway->statusKoneksi(),
            'driver' => config('services.wa.driver', 'evolution'),
        ];
    }

    public function isConnected(): bool
    {
        return (bool) ($this->status()['connected'] ?? false);
    }

    public function setup(): array
    {
        if (! ($this->gateway instanceof WaGatewayManagementInterface)) {
            return ['success' => false, 'message' => 'Driver aktif tidak mendukung pairing.'];
        }

        return $this->gateway->setup();
    }

    public function pairing(): array
    {
        if (! ($this->gateway instanceof WaGatewayManagementInterface)) {
            return ['success' => false, 'message' => 'Driver aktif tidak mendukung pairing.'];
        }

        return $this->gateway->pairing();
    }

    public function disconnect(): array
    {
        if (! ($this->gateway instanceof WaGatewayManagementInterface)) {
            return ['success' => false, 'message' => 'Driver aktif tidak mendukung disconnect.'];
        }

        return $this->gateway->disconnect();
    }
}
