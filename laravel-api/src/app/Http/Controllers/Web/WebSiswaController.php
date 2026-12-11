<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Setting;
use App\Models\Siswa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class WebSiswaController extends Controller
{
    public function index(Request $request): View
    {
        $query = Siswa::query()->with('jurusan')->orderBy('kelas')->orderBy('nama');

        if ($request->filled('cari')) {
            $cari = $request->cari;
            $query->where(fn ($q) => $q
                ->where('nama', 'like', "%{$cari}%")
                ->orWhere('nis', 'like', "%{$cari}%")
                ->orWhere('rfid_uid', 'like', "%{$cari}%")
            );
        }

        if ($request->filled('kelas')) {
            $query->where('kelas', $request->kelas);
        }

        if ($request->filled('jurusan_id')) {
            $query->where('jurusan_id', $request->jurusan_id);
        }

        $siswa = $query->paginate(20);
        $kelasList = Siswa::whereNotNull('kelas')->distinct()->orderBy('kelas')->pluck('kelas');
        $jurusanList = Jurusan::where('aktif', true)->orderBy('nama')->get();

        return view('siswa.index', compact('siswa', 'kelasList', 'jurusanList'));
    }

    public function create(Request $request): View
    {
        $jurusanList = Jurusan::where('aktif', true)->orderBy('nama')->get();
        $kelasMasterList = Kelas::where('aktif', true)->orderBy('nama')->get();
        $rememberDefaults = $request->session()->get('siswa.remember_defaults');
        $rememberReset = false;

        $rememberClassExists = $rememberDefaults
            && Kelas::where('aktif', true)->whereKey($rememberDefaults['kelas_id'])->exists();
        $rememberMajorExists = $rememberDefaults
            && Jurusan::where('aktif', true)->whereKey($rememberDefaults['jurusan_id'])->exists();

        if ($rememberDefaults && (! $rememberClassExists || ! $rememberMajorExists
            || $this->rememberedStudentCount($rememberDefaults) >= $rememberDefaults['target'])) {
            $request->session()->forget('siswa.remember_defaults');
            $rememberDefaults = null;
            $rememberReset = true;
        }

        $rememberStudentCount = $rememberDefaults
            ? $this->rememberedStudentCount($rememberDefaults)
            : 0;

        return view('siswa.create', compact(
            'jurusanList',
            'kelasMasterList',
            'rememberDefaults',
            'rememberReset',
            'rememberStudentCount',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'rfid_uid'   => 'required|string|max:20|unique:siswa,rfid_uid',
            'nis'        => 'nullable|string|max:20|unique:siswa,nis',
            'nama'       => 'required|string|max:100',
            'kelas_id'   => 'nullable|exists:kelas,id',
            'jurusan_id' => 'nullable|exists:jurusan,id',
            'no_hp_ortu' => 'nullable|string|max:20',
            'foto'       => 'nullable|image|max:2048',
            'remember_defaults' => 'sometimes|boolean',
            'remember_target' => 'nullable|required_if:remember_defaults,1|integer|min:1|max:1000',
        ]);

        if ($request->boolean('remember_defaults')) {
            $request->validate([
                'kelas_id' => 'required|exists:kelas,id',
                'jurusan_id' => 'required|exists:jurusan,id',
            ]);
        }

        $validated['rfid_uid'] = strtoupper($validated['rfid_uid']);
        $validated['kelas']    = $validated['kelas_id'] ? Kelas::find($validated['kelas_id'])->nama : null;

        if ($request->hasFile('foto')) {
            $validated['foto'] = $request->file('foto')->store('siswa', 'public');
        }

        $rememberTarget = isset($validated['remember_target']) ? (int) $validated['remember_target'] : null;
        unset($validated['remember_defaults'], $validated['remember_target']);

        Siswa::create($validated);

        $rememberReset = false;
        if ($request->boolean('remember_defaults')) {
            $rememberDefaults = [
                'kelas_id' => (int) $validated['kelas_id'],
                'jurusan_id' => (int) $validated['jurusan_id'],
                'target' => $rememberTarget,
            ];
            $request->session()->put('siswa.remember_defaults', $rememberDefaults);

            if ($this->rememberedStudentCount($rememberDefaults) >= $rememberDefaults['target']) {
                $request->session()->forget('siswa.remember_defaults');
                $rememberReset = true;
            }
        } else {
            $request->session()->forget('siswa.remember_defaults');
        }

        $message = "Siswa {$validated['nama']} berhasil didaftarkan.";
        if ($rememberReset) {
            $message .= ' Batas jumlah siswa tercapai; pengingat kelas dan jurusan sudah direset.';
        }

        return redirect()->route('siswa.index')->with('success', $message);
    }

    private function rememberedStudentCount(array $rememberDefaults): int
    {
        $kelas = Kelas::find($rememberDefaults['kelas_id']);

        return Siswa::query()
            ->where('aktif', true)
            ->where('jurusan_id', $rememberDefaults['jurusan_id'])
            ->where(function ($query) use ($rememberDefaults, $kelas) {
                $query->where('kelas_id', $rememberDefaults['kelas_id']);

                if ($kelas) {
                    $query->orWhere(fn ($legacy) => $legacy
                        ->whereNull('kelas_id')
                        ->where('kelas', $kelas->nama));
                }
            })
            ->count();
    }

    public function edit(Siswa $siswa): View
    {
        $jurusanList = Jurusan::where('aktif', true)->orderBy('nama')->get();
        $kelasMasterList = Kelas::where('aktif', true)->orderBy('nama')->get();

        return view('siswa.edit', compact('siswa', 'jurusanList', 'kelasMasterList'));
    }

    public function update(Request $request, Siswa $siswa): RedirectResponse
    {
        $validated = $request->validate([
            'rfid_uid'    => "required|string|max:20|unique:siswa,rfid_uid,{$siswa->id}",
            'nis'         => "nullable|string|max:20|unique:siswa,nis,{$siswa->id}",
            'nama'        => 'required|string|max:100',
            'kelas_id'    => 'nullable|exists:kelas,id',
            'jurusan_id'  => 'nullable|exists:jurusan,id',
            'no_hp_ortu'  => 'nullable|string|max:20',
            'aktif'       => 'sometimes|boolean',
            'foto'        => 'nullable|image|max:2048',
            'hapus_foto'  => 'sometimes|boolean',
        ]);

        $validated['rfid_uid'] = strtoupper($validated['rfid_uid']);
        $validated['aktif']    = $request->boolean('aktif');
        $validated['kelas']    = $validated['kelas_id'] ? Kelas::find($validated['kelas_id'])->nama : null;

        if ($request->hasFile('foto')) {
            if ($siswa->foto) {
                Storage::disk('public')->delete($siswa->foto);
            }
            $validated['foto'] = $request->file('foto')->store('siswa', 'public');
        } elseif ($request->boolean('hapus_foto') && $siswa->foto) {
            Storage::disk('public')->delete($siswa->foto);
            $validated['foto'] = null;
        }
        unset($validated['hapus_foto']);

        $siswa->update($validated);

        return redirect()->route('siswa.index')
            ->with('success', "Data {$siswa->nama} berhasil diperbarui.");
    }

    public function destroy(Siswa $siswa): RedirectResponse
    {
        $siswa->update(['aktif' => false]);

        return redirect()->route('siswa.index')
            ->with('success', "{$siswa->nama} telah dinonaktifkan.");
    }

    public function kartu(Siswa $siswa): View
    {
        $namaSekolah = Setting::get('nama_sekolah', 'Sistem Absensi');

        return view('siswa.kartu', compact('siswa', 'namaSekolah'));
    }

    public function kartuMassal(Request $request): View
    {
        $query = Siswa::query()->with('jurusan')->where('aktif', true)->orderBy('kelas')->orderBy('nama');

        if ($request->filled('cari')) {
            $cari = $request->cari;
            $query->where(fn ($q) => $q
                ->where('nama', 'like', "%{$cari}%")
                ->orWhere('nis', 'like', "%{$cari}%")
                ->orWhere('rfid_uid', 'like', "%{$cari}%")
            );
        }

        if ($request->filled('kelas')) {
            $query->where('kelas', $request->kelas);
        }

        if ($request->filled('jurusan_id')) {
            $query->where('jurusan_id', $request->jurusan_id);
        }

        $siswaList   = $query->get();
        $kelas       = $request->get('kelas');
        $namaSekolah = Setting::get('nama_sekolah', 'Sistem Absensi');

        return view('siswa.kartu-massal', compact('siswaList', 'kelas', 'namaSekolah'));
    }
}
