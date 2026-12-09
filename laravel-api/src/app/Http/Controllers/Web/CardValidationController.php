<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Siswa;
use App\Services\RfidLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CardValidationController extends Controller
{
    public function __construct(private RfidLogService $rfidLog) {}

    public function show(): View
    {
        $scanCursor = $this->rfidLog->latest()['id'] ?? '';

        return view('kartu.cek', compact('scanCursor'));
    }

    public function validateCard(Request $request): View
    {
        $validated = $request->validate([
            'rfid_uid' => 'required|string|max:20',
        ]);

        $uid = strtoupper(trim($validated['rfid_uid']));
        $siswa = Siswa::query()
            ->where('rfid_uid', $uid)
            ->first(['id', 'aktif']);

        $status = match (true) {
            $siswa === null => 'not_registered',
            $siswa->aktif   => 'active',
            default         => 'inactive',
        };

        $scanCursor = $this->rfidLog->latest()['id'] ?? '';

        return view('kartu.cek', compact('uid', 'status', 'scanCursor'));
    }

    public function latestScan(Request $request): JsonResponse
    {
        $latest = $this->rfidLog->latest();
        $after = (string) $request->query('after', '');

        if (! $latest || empty($latest['id']) || $latest['id'] === $after) {
            return response()->json(['changed' => false]);
        }

        return response()->json([
            'changed'    => true,
            'cursor'     => $latest['id'],
            'status'     => $this->statusFromScan($latest),
            'scanned_at' => $latest['time'],
        ]);
    }

    private function statusFromScan(array $scan): string
    {
        if (in_array($scan['status'] ?? null, ['masuk', 'keluar', 'sudah_lengkap', 'terlalu_cepat'], true)) {
            return 'active';
        }

        if (($scan['status'] ?? null) === 'tidak_dikenal') {
            return empty($scan['siswa_id']) ? 'not_registered' : 'inactive';
        }

        return 'unknown';
    }
}
