@extends('layouts.auth')
@section('title', 'Cek Validitas Kartu')

@section('content')
<div class="mb-7 flex flex-col items-center text-center">
    <div class="mb-4 flex h-16 w-16 items-center justify-center overflow-hidden rounded-2xl border border-slate-200 bg-white p-2 shadow-sm">
        <img src="{{ asset('images/logo-sekolah.png') }}" alt="{{ $namaSekolah }}" class="h-full w-full object-contain">
    </div>
    <h1 class="text-lg font-semibold tracking-tight text-slate-900">{{ $namaSekolah }}</h1>
    <p class="mt-1 text-sm text-slate-500">Pemeriksaan kartu RFID</p>
</div>

<x-card class="p-6 sm:p-8">
    <div class="mb-6">
        <h2 class="text-xl font-semibold tracking-tight text-slate-900">Cek Validitas Kartu</h2>
        <p class="mt-1 text-sm leading-6 text-slate-500">Aktifkan mode cek kartu untuk memeriksa kartu lewat ESP32, atau masukkan UID secara manual.</p>
    </div>

    @if(session('success'))
    <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('success') }}</div>
    @endif

    <div class="mb-5 rounded-lg border border-slate-200 bg-white p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-semibold text-slate-800">Mode perangkat {{ $selectedDeviceId }}</p>
                @if(($deviceMode['mode'] ?? 'attendance') === 'validation' && !($deviceMode['acknowledged'] ?? false))
                <p id="device-mode-message" class="mt-1 text-xs text-amber-700">Menunggu ESP32 menerima mode cek kartu. Tunggu konfirmasi sebelum memindai.</p>
                @elseif(($deviceMode['mode'] ?? 'attendance') === 'validation')
                <p id="device-mode-message" class="mt-1 text-xs text-amber-700">Cek kartu aktif. Mode kembali ke absensi otomatis dalam 5 menit.</p>
                @elseif(!($deviceMode['acknowledged'] ?? true))
                <p id="device-mode-message" class="mt-1 text-xs text-amber-700">Menunggu ESP32 kembali ke mode absensi. Tunggu konfirmasi sebelum memindai.</p>
                @else
                <p id="device-mode-message" class="mt-1 text-xs text-slate-500">Mode absensi aktif. Scan biasa tetap dicatat sebagai absensi.</p>
                @endif
            </div>
            <span id="device-mode-badge" class="rounded-full px-2.5 py-1 text-xs font-semibold {{ ($deviceMode['mode'] ?? 'attendance') === 'validation' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700' }}">
                {{ ($deviceMode['mode'] ?? 'attendance') === 'validation' ? 'Cek kartu' : 'Absensi' }}
            </span>
        </div>

        @auth
        <form method="POST" action="{{ route('kartu.mode') }}" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <div class="min-w-36">
                <x-label for="scan_device_id">ID perangkat</x-label>
                @if($devices->isNotEmpty())
                <x-select id="scan_device_id" name="device_id" class="w-36" onchange="window.location.href='{{ route('kartu.check') }}?device_id='+encodeURIComponent(this.value)">
                    @foreach($devices as $device)
                    <option value="{{ $device->device_id }}" {{ $selectedDeviceId === $device->device_id ? 'selected' : '' }}>
                        {{ $device->device_id }}{{ $device->nama ? ' · '.$device->nama : '' }}
                    </option>
                    @endforeach
                    @if(!$devices->contains('device_id', $selectedDeviceId))
                    <option value="{{ $selectedDeviceId }}" selected>{{ $selectedDeviceId }}</option>
                    @endif
                </x-select>
                @else
                <x-input id="scan_device_id" name="device_id" value="{{ $selectedDeviceId }}" maxlength="10" required class="w-28" />
                @endif
            </div>
            <x-button.primary name="mode" value="validation" type="submit">Mulai cek kartu (5 menit)</x-button.primary>
            <button name="mode" value="attendance" type="submit" class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-50">
                Kembali ke mode absensi
            </button>
        </form>
        @else
        <p class="mt-3 text-xs text-slate-500">Petugas perlu masuk untuk mengubah mode perangkat. Pemeriksaan UID manual tetap tersedia.</p>
        @endauth
    </div>

    <div id="device-scan-result" class="mb-5 flex items-start gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4" role="status" aria-live="polite">
        <svg id="device-scan-icon" class="mt-0.5 h-5 w-5 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
            <rect x="3" y="5" width="18" height="14" rx="2" stroke-width="1.8" />
            <path d="M3 10h18m-13 4h4" stroke-width="1.8" stroke-linecap="round" />
        </svg>
        <div>
            <p id="device-scan-title" class="text-sm font-semibold text-slate-800">Menunggu scan dari alat</p>
            <p id="device-scan-message" class="mt-0.5 text-sm text-slate-600">Hasil scan terbaru akan ditampilkan otomatis.</p>
            <p id="device-scan-uid" class="mt-1 hidden font-mono text-xs tracking-wider text-slate-500"></p>
            <p id="device-scan-time" class="mt-1 hidden text-xs text-slate-500"></p>
            <div id="device-student-details" class="mt-3 hidden border-t border-emerald-200 pt-3">
                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    <div class="col-span-2"><dt class="text-xs text-slate-500">Nama siswa</dt><dd id="device-student-name" class="mt-0.5 font-semibold text-slate-900"></dd></div>
                    <div><dt class="text-xs text-slate-500">NIS</dt><dd id="device-student-nis" class="mt-0.5 font-medium text-slate-800"></dd></div>
                    <div><dt class="text-xs text-slate-500">Kelas</dt><dd id="device-student-class" class="mt-0.5 font-medium text-slate-800"></dd></div>
                    <div class="col-span-2"><dt class="text-xs text-slate-500">Jurusan</dt><dd id="device-student-major" class="mt-0.5 font-medium text-slate-800"></dd></div>
                </dl>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('kartu.validate') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="device_id" value="{{ $selectedDeviceId }}">

        <div>
            <x-label for="rfid_uid">UID Kartu RFID</x-label>
            <x-input id="rfid_uid" name="rfid_uid" value="{{ old('rfid_uid', $uid ?? '') }}"
                     placeholder="Contoh: AABBCCDD" required autofocus autocomplete="off" spellcheck="false"
                     class="font-mono uppercase tracking-widest @error('rfid_uid') border-red-400 bg-red-50 @enderror" />
            @error('rfid_uid')
            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <x-button.primary type="submit" class="w-full py-2.5">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                <circle cx="10.8" cy="10.8" r="6.8" stroke-width="1.8" />
                <path d="m16 16 4.5 4.5M8 10.8h5.6M10.8 8v5.6" stroke-width="1.8" stroke-linecap="round" />
            </svg>
            Periksa Kartu
        </x-button.primary>
    </form>

    @isset($status)
        @if($status === 'active')
        <div class="mt-6 flex items-start gap-3 rounded-lg border border-emerald-200 bg-emerald-50 p-4" role="status" aria-live="polite">
            <svg class="mt-0.5 h-5 w-5 shrink-0 text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                <circle cx="12" cy="12" r="9" stroke-width="1.8" />
                <path d="m8 12 2.5 2.5L16 9" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <div>
                <p class="text-sm font-semibold text-emerald-900">Kartu valid</p>
                <p class="mt-0.5 text-sm text-emerald-800">Kartu terdaftar dan berstatus aktif.</p>
                @if($student)
                <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 border-t border-emerald-200 pt-3 text-sm">
                    <div class="col-span-2"><dt class="text-xs text-emerald-700">Nama siswa</dt><dd class="mt-0.5 font-semibold text-emerald-950">{{ $student['nama'] }}</dd></div>
                    <div><dt class="text-xs text-emerald-700">NIS</dt><dd class="mt-0.5 font-medium text-emerald-900">{{ $student['nis'] ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-emerald-700">Kelas</dt><dd class="mt-0.5 font-medium text-emerald-900">{{ $student['kelas'] ?: '—' }}</dd></div>
                    <div class="col-span-2"><dt class="text-xs text-emerald-700">Jurusan</dt><dd class="mt-0.5 font-medium text-emerald-900">{{ $student['jurusan'] ?: '—' }}</dd></div>
                </dl>
                @endif
            </div>
        </div>
        @elseif($status === 'inactive')
        <div class="mt-6 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4" role="status" aria-live="polite">
            <svg class="mt-0.5 h-5 w-5 shrink-0 text-amber-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                <circle cx="12" cy="12" r="9" stroke-width="1.8" />
                <path d="M12 8v5m0 3h.01" stroke-width="1.8" stroke-linecap="round" />
            </svg>
            <div>
                <p class="text-sm font-semibold text-amber-900">Kartu nonaktif</p>
                <p class="mt-0.5 text-sm text-amber-800">Kartu terdaftar, tetapi belum dapat digunakan. Silakan hubungi petugas sekolah.</p>
            </div>
        </div>
        @else
        <div class="mt-6 flex items-start gap-3 rounded-lg border border-red-200 bg-red-50 p-4" role="status" aria-live="polite">
            <svg class="mt-0.5 h-5 w-5 shrink-0 text-red-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                <circle cx="12" cy="12" r="9" stroke-width="1.8" />
                <path d="M9 9l6 6m0-6-6 6" stroke-width="1.8" stroke-linecap="round" />
            </svg>
            <div>
                <p class="text-sm font-semibold text-red-900">Kartu belum terdaftar</p>
                <p class="mt-0.5 text-sm text-red-800">UID ini tidak ditemukan. Silakan hubungi petugas sekolah untuk mendaftarkan kartu.</p>
            </div>
        </div>
        @endif
    @endisset

    <p class="mt-5 text-xs leading-5 text-slate-500">
        Scan melalui mode cek kartu memakai endpoint validasi terpisah dan tidak membuat catatan absensi. Pemeriksaan UID manual juga tidak membuat catatan absensi.
    </p>
</x-card>

<a href="{{ route('login') }}" class="mt-6 inline-flex w-full items-center justify-center gap-2 text-sm font-medium text-slate-500 transition-colors hover:text-blue-700">
    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4m-4-4 5-5-5-5m5 5H3" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
    </svg>
    <span>Masuk sebagai petugas</span>
</a>
@endsection

@push('scripts')
<script>
(() => {
    const panel = document.getElementById('device-scan-result');
    if (!panel) return;

    let cursor = @json($scanCursor ?? '');
    const deviceId = @json($selectedDeviceId);
    const modeUrl = @json(route('api.devices.scan-mode', ['deviceId' => $selectedDeviceId]));
    let polling = false;

    const states = {
        active: {
            panel: 'border-emerald-200 bg-emerald-50',
            icon: 'text-emerald-700',
            title: 'Kartu valid',
            message: 'Kartu terdaftar dan berstatus aktif.',
        },
        inactive: {
            panel: 'border-amber-200 bg-amber-50',
            icon: 'text-amber-700',
            title: 'Kartu nonaktif',
            message: 'Kartu terdaftar tetapi belum dapat digunakan. Hubungi petugas sekolah.',
        },
        not_registered: {
            panel: 'border-red-200 bg-red-50',
            icon: 'text-red-700',
            title: 'Kartu belum terdaftar',
            message: 'UID tidak ditemukan. Hubungi petugas sekolah untuk mendaftarkan kartu.',
        },
        unknown: {
            panel: 'border-slate-200 bg-slate-50',
            icon: 'text-slate-600',
            title: 'Status scan tidak tersedia',
            message: 'Silakan pindai ulang kartu atau periksa UID secara manual.',
        },
    };

    function renderScan(data) {
        const state = states[data.status] || states.unknown;
        const icon = document.getElementById('device-scan-icon');
        const scanTime = document.getElementById('device-scan-time');

        panel.className = `mb-5 flex items-start gap-3 rounded-lg border p-4 ${state.panel}`;
        icon.className = `mt-0.5 h-5 w-5 shrink-0 ${state.icon}`;
        document.getElementById('device-scan-title').textContent = state.title;
        document.getElementById('device-scan-message').textContent = state.message;
        const uid = document.getElementById('device-scan-uid');
        if (data.uid) {
            uid.textContent = `UID: ${data.uid}`;
            uid.classList.remove('hidden');
        } else {
            uid.classList.add('hidden');
        }

        const studentDetails = document.getElementById('device-student-details');
        if (data.status === 'active' && data.student) {
            document.getElementById('device-student-name').textContent = data.student.nama || '—';
            document.getElementById('device-student-nis').textContent = data.student.nis || '—';
            document.getElementById('device-student-class').textContent = data.student.kelas || '—';
            document.getElementById('device-student-major').textContent = data.student.jurusan || '—';
            studentDetails.classList.remove('hidden');
        } else {
            studentDetails.classList.add('hidden');
        }

        const receivedAt = new Date(Number(data.scanned_at) * 1000);
        scanTime.textContent = `Scan diterima pukul ${receivedAt.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' })}`;
        scanTime.classList.remove('hidden');
    }

    async function pollDeviceScan() {
        if (polling || document.hidden) return;
        polling = true;

        try {
            const url = new URL(@json(route('kartu.latest-scan')), window.location.origin);
            if (cursor) url.searchParams.set('after', cursor);
            url.searchParams.set('device_id', deviceId);

            const response = await fetch(url, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
            });

            if (!response.ok) return;

            const result = await response.json();
            if (!result.changed) return;

            cursor = result.cursor || cursor;
            renderScan(result);
        } catch (error) {
            // The next poll retries if the app or network is temporarily unavailable.
        } finally {
            polling = false;
        }
    }

    async function pollDeviceMode() {
        try {
            const response = await fetch(modeUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;

            const state = await response.json();
            const badge = document.getElementById('device-mode-badge');
            const message = document.getElementById('device-mode-message');
            if (!badge || !message) return;

            badge.textContent = state.mode === 'validation' ? 'Cek kartu' : 'Absensi';
            badge.className = `rounded-full px-2.5 py-1 text-xs font-semibold ${state.mode === 'validation' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700'}`;

            if (!state.acknowledged) {
                message.textContent = `Menunggu ESP32 beralih ke mode ${state.mode === 'validation' ? 'cek kartu' : 'absensi'}. Tunggu konfirmasi sebelum memindai.`;
                message.className = 'mt-1 text-xs text-amber-700';
            } else if (state.mode === 'validation') {
                message.textContent = 'Cek kartu aktif. Mode kembali ke absensi otomatis dalam 5 menit.';
                message.className = 'mt-1 text-xs text-amber-700';
            } else {
                message.textContent = 'Mode absensi aktif. Scan biasa tetap dicatat sebagai absensi.';
                message.className = 'mt-1 text-xs text-slate-500';
            }
        } catch (error) {
            // The next poll retries if the app or network is temporarily unavailable.
        }
    }

    pollDeviceScan();
    pollDeviceMode();
    window.setInterval(pollDeviceScan, 3000);
    window.setInterval(pollDeviceMode, 2000);
})();
</script>
@endpush
