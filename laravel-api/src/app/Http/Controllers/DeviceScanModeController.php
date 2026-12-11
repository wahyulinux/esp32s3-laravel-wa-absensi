<?php

namespace App\Http\Controllers;

use App\Services\DeviceScanModeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceScanModeController extends Controller
{
    public function show(string $deviceId, DeviceScanModeService $scanMode): JsonResponse
    {
        $state = $scanMode->current($deviceId);

        return response()->json([
            'success' => true,
            'device_id' => strtoupper($deviceId),
            'mode' => $state['mode'],
            'expires_at' => $state['expires_at'],
            'acknowledged' => $state['acknowledged'],
        ]);
    }

    public function acknowledge(string $deviceId, Request $request, DeviceScanModeService $scanMode): JsonResponse
    {
        $validated = $request->validate(['mode' => 'required|in:validation,attendance']);
        $accepted = $scanMode->acknowledge($deviceId, $validated['mode']);

        return response()->json(['success' => $accepted], $accepted ? 200 : 409);
    }
}
