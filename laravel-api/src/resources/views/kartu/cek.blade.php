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
        <p class="mt-1 text-sm leading-6 text-slate-500">Pindai kartu atau masukkan UID untuk memeriksa apakah kartu dapat digunakan.</p>
    </div>

    <form method="POST" action="{{ route('kartu.validate') }}" class="space-y-5">
        @csrf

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
        Pembaca RFID dapat digunakan jika terhubung sebagai keyboard. Setelah UID terbaca, tekan Enter atau pilih tombol Periksa Kartu.
    </p>
</x-card>

<a href="{{ route('login') }}" class="mt-6 inline-flex w-full items-center justify-center gap-2 text-sm font-medium text-slate-500 transition-colors hover:text-blue-700">
    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4m-4-4 5-5-5-5m5 5H3" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
    </svg>
    <span>Masuk sebagai petugas</span>
</a>
@endsection
