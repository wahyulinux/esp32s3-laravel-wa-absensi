<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Siswa;
use App\Services\CardValidationScanService;
use App\Services\DeviceScanModeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CardValidationController extends Controller
{
    public function __construct(
        private CardValidationScanService $scans,
        private DeviceScanModeService $scanMode,
    ) {}

    public function show(Request $request): View
    {
        $request->validate(['device_id' => 'nullable|alpha_dash|max:10']);
        $devices = Device::query()->orderBy('device_id')->get(['device_id', 'nama', 'last_seen']);
        $selectedDeviceId = strtoupper((string) $request->query(
            'device_id',
            $devices->first()?->device_id ?? 'R3'
        ));
        $latestScan = $this->scans->latest($selectedDeviceId);
        $scanCursor = $latestScan['id'] ?? '';
        $deviceMode = $this->scanMode->current($selectedDeviceId);

        return view('kartu.cek', compact('devices', 'selectedDeviceId', 'scanCursor', 'deviceMode'));
    }

    public function validateCard(Request $request): View
    {
        $validated = $request->validate([
            'rfid_uid' => 'required|string|max:20',
            'device_id' => 'nullable|alpha_dash|max:10',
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

        $selectedDeviceId = strtoupper((string) $request->input('device_id', 'R3'));
        $scanCursor = $this->scans->latest($selectedDeviceId)['id'] ?? '';

        $devices = Device::query()->orderBy('device_id')->get(['device_id', 'nama', 'last_seen']);
        $deviceMode = $this->scanMode->current($selectedDeviceId);

        return view('kartu.cek', compact(
            'uid',
            'status',
            'student',
            'devices',
            'selectedDeviceId',
            'scanCursor',
            'deviceMode',
        ));
    }

    public function latestScan(Request $request): JsonResponse
    {
        $validated = $request->validate(['device_id' => 'required|string|max:10']);
        $latest = $this->scans->latest(strtoupper($validated['device_id']));
        $after = (string) $request->query('after', '');

        if (! $latest || empty($latest['id']) || $latest['id'] === $after) {
            return response()->json(['changed' => false]);
        }

        return response()->json([
            'changed' => true,
            'cursor' => $latest['id'],
            'uid' => $latest['rfid_uid'],
            'device_id' => $latest['device_id'],
            'status' => $latest['status'],
            'student' => $latest['student'],
            'scanned_at' => $latest['time'],
        ]);
    }

    public function setDeviceMode(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate([
            'device_id' => 'required|alpha_dash|max:10',
            'mode' => 'required|in:validation,attendance',
        ]);
        $deviceId = strtoupper(trim($validated['device_id']));

        if ($validated['mode'] === 'validation') {
            $this->scanMode->startValidation($deviceId);
            $message = "Mode cek kartu aktif untuk perangkat {$deviceId} selama 5 menit.";
        } else {
            $this->scanMode->stopValidation($deviceId);
            $message = "Mode absensi dipulihkan untuk perangkat {$deviceId}.";
        }

        return redirect()->route('kartu.check', ['device_id' => $deviceId])->with('success', $message);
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
