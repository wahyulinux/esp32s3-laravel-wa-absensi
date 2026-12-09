<?php

namespace App\Contracts;

interface WaGatewayInterface
{
    public function kirimTeks(string $tujuan, string $pesan): bool;

    public function kirimFoto(string $tujuan, string $caption, string $pathFoto): bool;

    public function statusKoneksi(): array;
}
