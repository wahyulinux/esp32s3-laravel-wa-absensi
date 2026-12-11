<?php

namespace App\Services;

use App\Models\Siswa;

class CardValidationService
{
    public function __construct(private CardValidationScanService $scans) {}

    public function check(string $uid, string $deviceId): array
    {
        $uid = strtoupper(trim($uid));
        $deviceId = strtoupper(trim($deviceId));
        $siswa = Siswa::query()
            ->with('jurusan:id,nama')
            ->where('rfid_uid', $uid)
            ->first(['id', 'aktif', 'nama', 'nis', 'kelas', 'jurusan_id']);

        $status = match (true) {
            $siswa === null => 'not_registered',
            $siswa->aktif => 'active',
            default => 'inactive',
        };

        $student = $status === 'active' ? [
            'nama' => $siswa->nama,
            'nis' => $siswa->nis,
            'kelas' => $siswa->kelas,
            'jurusan' => $siswa->jurusan?->nama,
        ] : null;

        $this->scans->append($deviceId, $uid, $status, $student);

        return [
            'success' => true,
            'status' => $status,
            'message' => match ($status) {
                'active' => 'Kartu terdaftar dan aktif',
                'inactive' => 'Kartu terdaftar tetapi nonaktif',
                default => 'Kartu belum terdaftar',
            },
            'student' => $student,
        ];
    }
}
