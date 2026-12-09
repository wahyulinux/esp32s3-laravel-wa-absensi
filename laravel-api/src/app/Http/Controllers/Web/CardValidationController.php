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
            ->with('jurusan:id,nama')
            ->where('rfid_uid', $uid)
            ->first(['id', 'aktif', 'nama', 'nis', 'kelas', 'jurusan_id']);

        $status = match (true) {
            $siswa === null => 'not_registered',
            $siswa->aktif   => 'active',
            default         => 'inactive',
        };
        $student = $status === 'active' ? $this->studentDetails($siswa) : null;

        $scanCursor = $this->rfidLog->latest()['id'] ?? '';

        return view('kartu.cek', compact('uid', 'status', 'student', 'scanCursor'));
    }

    public function latestScan(Request $request): JsonResponse
    {
        $latest = $this->rfidLog->latest();
        $after = (string) $request->query('after', '');

        if (! $latest || empty($latest['id']) || $latest['id'] === $after) {
            return response()->json(['changed' => false]);
        }

        $result = $this->scanResult($latest);

        return response()->json([
            'changed'    => true,
            'cursor'     => $latest['id'],
            'status'     => $result['status'],
            'student'    => $result['student'],
            'scanned_at' => $latest['time'],
        ]);
    }

    private function scanResult(array $scan): array
    {
        if (empty($scan['siswa_id'])) {
            return ['status' => 'not_registered', 'student' => null];
        }

        $siswa = Siswa::query()
            ->with('jurusan:id,nama')
            ->find($scan['siswa_id'], ['id', 'aktif', 'nama', 'nis', 'kelas', 'jurusan_id']);

        if (! $siswa) {
            return ['status' => 'not_registered', 'student' => null];
        }

        if (! $siswa->aktif) {
            return ['status' => 'inactive', 'student' => null];
        }

        return ['status' => 'active', 'student' => $this->studentDetails($siswa)];
    }

    private function studentDetails(Siswa $siswa): array
    {
        return [
            'nama'    => $siswa->nama,
            'nis'     => $siswa->nis,
            'kelas'   => $siswa->kelas,
            'jurusan' => $siswa->jurusan?->nama,
        ];
    }
}
