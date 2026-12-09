<?php

namespace App\Contracts;

interface WaGatewayManagementInterface
{
    public function setup(): array;

    public function pairing(): array;

    public function disconnect(): array;
}
