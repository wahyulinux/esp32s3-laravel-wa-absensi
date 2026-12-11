<?php

namespace App\Http\Controllers;

use App\Services\CardValidationService;
use App\Services\DeviceScanModeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CardValidationApiController extends Controller
{
    public function store(Request $request, CardValidationService $cards, DeviceScanModeService $scanMode): JsonResponse
    {
        $validated = $request->validate([
            'rfid_uid' => 'required|string|max:20',
            'device_id' => 'required|alpha_dash|max:10',
        ]);

        $uid = strtoupper(trim($validated['rfid_uid']));
        $deviceId = strtoupper(trim($validated['device_id']));
        if ($scanMode->current($deviceId)['mode'] !== 'validation') {
            return response()->json([
                'success' => false,
                'status' => 'wrong_mode',
                'message' => 'Perangkat sedang dalam mode absensi.',
            ], 409);
        }

        return response()->json($cards->check($uid, $deviceId));
    }
}
