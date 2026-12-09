<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\WaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class WaGatewayController extends Controller
{
    public function index(): View
    {
        return view('wa-gateway.index', [
            'driver' => config('services.wa.driver', 'evolution'),
            'initialPairing' => Cache::pull('wa-gateway.pairing.latest'),
        ]);
    }

    public function status(WaService $wa): JsonResponse
    {
        return response()->json($wa->status());
    }

    public function pairing(WaService $wa): JsonResponse
    {
        return response()->json($wa->setup());
    }

    public function disconnect(WaService $wa): JsonResponse
    {
        return response()->json($wa->disconnect());
    }
}
