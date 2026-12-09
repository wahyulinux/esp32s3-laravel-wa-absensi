@extends('layouts.app')

@section('title', 'Koneksi WhatsApp')
@section('breadcrumb')<span class="truncate font-medium text-slate-700">Koneksi WhatsApp</span>@endsection

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Koneksi WhatsApp</h1>
        <p class="mt-1 text-sm text-slate-500">Status gateway aktif dan pairing nomor untuk notifikasi absensi.</p>
    </div>

    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Driver aktif</p>
                <p class="mt-1 text-lg font-semibold text-slate-900">{{ $driver === 'evolution' ? 'Evolution API' : 'Legacy Baileys' }}</p>
                <p id="wa-connection-state" class="mt-1 text-sm text-slate-500">Memeriksa koneksi…</p>
            </div>
            <button id="wa-pair-button" type="button" onclick="requestWaPairing()" class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-60">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="3" width="7" height="7" rx="1" stroke-width="1.8"/><rect x="14" y="3" width="7" height="7" rx="1" stroke-width="1.8"/><rect x="3" y="14" width="7" height="7" rx="1" stroke-width="1.8"/><path d="M14 14h3v3h-3zm4 4h3v3h-3zm0-4h3m-7 7v-1" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Tampilkan QR
            </button>
        </div>

        <div id="wa-pair-result" class="mt-6 hidden rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700"></div>
        <div id="wa-qr-panel" class="mt-6 hidden flex-col items-center gap-3 border-t border-slate-200 pt-6">
            <img id="wa-qr-image" alt="QR pairing WhatsApp" class="h-64 w-64 rounded-lg border border-slate-200 bg-white p-2 object-contain">
            <p id="wa-pairing-code" class="font-mono text-lg font-semibold tracking-widest text-slate-900"></p>
            <p class="max-w-md text-center text-sm text-slate-500">Di aplikasi WhatsApp, buka Perangkat tertaut lalu pilih Tautkan perangkat dan scan QR ini.</p>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
const waStatusUrl = @json(route('wa-gateway.status'));
const waPairingUrl = @json(route('wa-gateway.pairing'));
const waCsrf = @json(csrf_token());
const initialWaPairing = @json($initialPairing);
const waConnectionState = document.getElementById('wa-connection-state');
const waPairButton = document.getElementById('wa-pair-button');

async function refreshWaStatus() {
    try {
        const response = await fetch(waStatusUrl, {headers: {'Accept': 'application/json'}});
        const data = await response.json();
        if (!response.ok || !data.online) {
            waConnectionState.textContent = 'Gateway tidak dapat dijangkau';
        } else if (data.connected) {
            waConnectionState.textContent = 'Terhubung dan siap mengirim notifikasi';
        } else if (data.state === 'connecting') {
            waConnectionState.textContent = 'Menunggu pemindaian QR';
        } else {
            waConnectionState.textContent = 'Belum terhubung';
        }
    } catch (_) {
        waConnectionState.textContent = 'Gateway tidak dapat dijangkau';
    }
}

async function requestWaPairing() {
    waPairButton.disabled = true;
    const resultPanel = document.getElementById('wa-pair-result');
    const qrPanel = document.getElementById('wa-qr-panel');
    resultPanel.classList.remove('hidden');
    resultPanel.textContent = 'Meminta QR dari gateway…';
    qrPanel.classList.add('hidden');

    try {
        const response = await fetch(waPairingUrl, {
            method: 'POST',
            headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': waCsrf},
        });
        const data = await response.json();
        displayWaPairing(data);

        if (data.connected) refreshWaStatus();
    } catch (_) {
        resultPanel.textContent = 'Gagal menghubungi gateway. Periksa container dan konfigurasi.';
    } finally {
        waPairButton.disabled = false;
    }
}

function displayWaPairing(data) {
    const resultPanel = document.getElementById('wa-pair-result');
    const qrPanel = document.getElementById('wa-qr-panel');
    const qrImage = document.getElementById('wa-qr-image');
    resultPanel.classList.remove('hidden');
    resultPanel.textContent = data.message || (data.success ? 'QR siap dipindai.' : 'QR belum tersedia.');

    if (data.url) {
        resultPanel.textContent = '';
        const link = document.createElement('a');
        link.href = data.url;
        link.target = '_blank';
        link.rel = 'noopener';
        link.className = 'font-semibold text-blue-700 underline';
        link.textContent = 'Buka halaman pairing gateway lama';
        resultPanel.append(link);
    }

    if (data.qr_base64 || data.pairing_code) {
        if (data.qr_base64) {
            qrImage.src = data.qr_base64.startsWith('data:') ? data.qr_base64 : `data:image/png;base64,${data.qr_base64}`;
            qrImage.classList.remove('hidden');
        } else {
            qrImage.classList.add('hidden');
            qrImage.removeAttribute('src');
        }
        document.getElementById('wa-pairing-code').textContent = data.pairing_code || '';
        qrPanel.classList.remove('hidden');
        qrPanel.classList.add('flex');
    }
}

refreshWaStatus();
setInterval(refreshWaStatus, 10000);
if (initialWaPairing) displayWaPairing(initialWaPairing);
</script>
@endpush
