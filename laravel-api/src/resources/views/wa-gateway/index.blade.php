@extends('layouts.app')

@section('title', 'Koneksi WhatsApp')
@section('breadcrumb')<span class="truncate font-medium text-slate-700">Koneksi WhatsApp</span>@endsection

@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <header>
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Koneksi WhatsApp</h1>
        <p class="mt-1 text-sm text-slate-600">Kelola koneksi nomor untuk notifikasi absensi.</p>
    </header>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4 p-6">
            <div class="min-w-0">
                <p class="text-xs font-medium text-slate-500">Driver aktif</p>
                <p class="mt-1 text-lg font-semibold text-slate-900">{{ $driver === 'evolution' ? 'Evolution API' : 'Legacy Baileys' }}</p>
                <div class="mt-2 flex items-center gap-2">
                    <span id="wa-status-dot" class="h-2 w-2 shrink-0 rounded-full bg-slate-400"></span>
                    <p id="wa-connection-state" aria-live="polite" class="text-sm text-slate-600">Memeriksa koneksi</p>
                </div>
            </div>

            <button id="wa-pair-button" type="button" onclick="requestWaPairing()" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-60">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <rect x="3" y="3" width="7" height="7" rx="1" stroke-width="1.8"/>
                    <rect x="14" y="3" width="7" height="7" rx="1" stroke-width="1.8"/>
                    <rect x="3" y="14" width="7" height="7" rx="1" stroke-width="1.8"/>
                    <path d="M14 14h3v3h-3zm4 4h3v3h-3zm0-4h3m-7 7v-1" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span id="wa-pair-button-label">Tampilkan QR</span>
            </button>
        </div>

        <div class="border-t border-slate-200 px-6 py-5">
            <div class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
                <p class="text-sm leading-6 text-slate-700">Buka WhatsApp di ponsel, pilih <span class="font-medium">Perangkat tertaut</span>, lalu tautkan perangkat dengan QR.</p>
                <p class="mt-1 text-xs leading-5 text-slate-500">QR diperbarui otomatis selama halaman ini terbuka. Jika perlu, gunakan tombol untuk meminta QR baru.</p>
            </div>

            <div id="wa-pair-result" role="status" aria-live="polite" class="mt-4 hidden break-words rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700"></div>

            <div id="wa-qr-panel" class="mt-6 hidden border-t border-slate-200 pt-6">
                <div class="mx-auto flex max-w-sm flex-col items-center gap-4 text-center">
                    <div class="flex h-72 w-72 max-w-full items-center justify-center rounded-xl border border-slate-200 bg-white p-3">
                        <div id="wa-qr-placeholder" class="flex flex-col items-center gap-3 px-4 text-slate-500" role="status" aria-live="polite">
                            <svg class="h-7 w-7 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <rect x="3" y="3" width="7" height="7" rx="1" stroke-width="1.6"></rect>
                                <rect x="14" y="3" width="7" height="7" rx="1" stroke-width="1.6"></rect>
                                <rect x="3" y="14" width="7" height="7" rx="1" stroke-width="1.6"></rect>
                                <path d="M14 14h3v3h-3zm4 4h3v3h-3zm0-4h3m-7 7v-1" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"></path>
                            </svg>
                            <span id="wa-qr-placeholder-text" class="text-sm">Meminta QR terbaru</span>
                        </div>
                        <img id="wa-qr-image" alt="QR untuk menautkan WhatsApp" class="hidden h-full w-full object-contain" />
                    </div>

                    <div class="w-full space-y-2">
                        <p id="wa-qr-live-state" class="text-sm font-medium text-slate-700">Menunggu QR dari Evolution API</p>
                    <p class="text-xs text-slate-500">QR terakhir berubah: <time id="wa-qr-updated">—</time></p>
                    </div>

                    <div id="wa-pairing-code-wrap" class="hidden w-full rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
                        <p class="text-xs text-slate-500">Kode tautan</p>
                        <p id="wa-pairing-code" class="mt-1 break-all font-mono text-lg font-semibold tracking-wide text-slate-900"></p>
                    </div>

                    <p class="max-w-sm text-sm leading-6 text-slate-600">Di WhatsApp, buka <span class="font-medium">Perangkat tertaut</span> → <span class="font-medium">Tautkan perangkat</span>, lalu arahkan kamera ke QR.</p>
                </div>
            </div>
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
const waStatusDot = document.getElementById('wa-status-dot');
const waPairButton = document.getElementById('wa-pair-button');
const waPairButtonLabel = document.getElementById('wa-pair-button-label');
const waPairResult = document.getElementById('wa-pair-result');
const waQrPanel = document.getElementById('wa-qr-panel');
const waQrImage = document.getElementById('wa-qr-image');
const waQrPlaceholder = document.getElementById('wa-qr-placeholder');
const waQrPlaceholderText = document.getElementById('wa-qr-placeholder-text');
const waQrLiveState = document.getElementById('wa-qr-live-state');
const waQrUpdated = document.getElementById('wa-qr-updated');
const waPairingCodeWrap = document.getElementById('wa-pairing-code-wrap');
const waPairingCode = document.getElementById('wa-pairing-code');

let waPairingActive = false;
let waPairingRequestPending = false;
let waQrPollTimer = null;

function setWaConnectionState(label, tone) {
    waConnectionState.textContent = label;
    waStatusDot.className = `h-2 w-2 shrink-0 rounded-full ${tone}`;
}

function showWaQrPlaceholder(message) {
    waQrPlaceholderText.textContent = message;
    waQrPlaceholder.classList.remove('hidden');
    waQrImage.classList.add('hidden');
}

function startWaQrPolling() {
    waPairingActive = true;
    if (waQrPollTimer !== null) return;

    waQrPollTimer = window.setInterval(() => requestWaPairing(true), 7000);
}

function stopWaQrPolling() {
    waPairingActive = false;
    if (waQrPollTimer !== null) {
        window.clearInterval(waQrPollTimer);
        waQrPollTimer = null;
    }
}

async function refreshWaStatus() {
    try {
        const response = await fetch(waStatusUrl, {headers: {'Accept': 'application/json'}});
        const data = await response.json();

        if (!response.ok || !data.online) {
            setWaConnectionState('Gateway tidak dapat dijangkau', 'bg-red-500');
            return;
        }

        if (data.connected) {
            setWaConnectionState('Terhubung dan siap mengirim notifikasi', 'bg-emerald-600');
            stopWaQrPolling();
            waQrPanel.classList.add('hidden');
            waPairResult.classList.remove('hidden');
            waPairResult.textContent = 'WhatsApp sudah terhubung.';
            return;
        }

        if (data.state === 'connecting') {
            setWaConnectionState('Menunggu pemindaian QR', 'bg-amber-500');
            if (!waPairingActive) {
                waQrPanel.classList.remove('hidden');
                showWaQrPlaceholder('Mengambil QR aktif');
                startWaQrPolling();
                requestWaPairing(true);
            }
            return;
        }

        setWaConnectionState('Belum terhubung', 'bg-slate-400');
    } catch (_) {
        setWaConnectionState('Gateway tidak dapat dijangkau', 'bg-red-500');
    }
}

async function requestWaPairing(silent = false) {
    if (waPairingRequestPending) return;

    waPairingRequestPending = true;
    if (!silent) {
        waPairButton.disabled = true;
        waPairButtonLabel.textContent = 'Meminta QR';
        waQrPanel.classList.remove('hidden');
        showWaQrPlaceholder('Meminta QR terbaru');
        waPairResult.classList.remove('hidden');
        waPairResult.textContent = 'Menghubungi Evolution API';
        startWaQrPolling();
    }

    try {
        const response = await fetch(waPairingUrl, {
            method: 'POST',
            headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': waCsrf},
        });
        const data = await response.json();
        displayWaPairing(data);

        if (data.connected) {
            setWaConnectionState('Terhubung dan siap mengirim notifikasi', 'bg-emerald-600');
            waQrPanel.classList.add('hidden');
            stopWaQrPolling();
        } else if (data.success && (data.qr_base64 || data.pairing_code)) {
            setWaConnectionState('Menunggu pemindaian QR', 'bg-amber-500');
            waQrLiveState.textContent = 'QR aktif dan diperbarui otomatis';
            startWaQrPolling();
        } else {
            if (waPairingActive) {
                waQrLiveState.textContent = 'QR belum tersedia, mencoba kembali otomatis';
                showWaQrPlaceholder(data.message || 'Menunggu QR terbaru');
            }
        }
    } catch (_) {
        const message = 'Gagal menghubungi gateway. Periksa koneksi dan container.';
        if (!silent) {
            waPairResult.classList.remove('hidden');
            waPairResult.textContent = message;
        }
        waQrLiveState.textContent = 'Koneksi terputus, mencoba kembali otomatis';
        showWaQrPlaceholder(message);
    } finally {
        waPairingRequestPending = false;
        waPairButton.disabled = false;
        waPairButtonLabel.textContent = 'Minta QR baru';
    }
}

function displayWaPairing(data) {
    waPairResult.classList.remove('hidden');
    waPairResult.textContent = data.message || (data.success ? 'QR siap dipindai.' : 'QR belum tersedia.');

    if (data.url) {
        waPairResult.textContent = '';
        const link = document.createElement('a');
        link.href = data.url;
        link.target = '_blank';
        link.rel = 'noopener';
        link.className = 'font-medium text-blue-700 underline underline-offset-2';
        link.textContent = 'Buka halaman pairing gateway lama';
        waPairResult.append(link);
    }

    if (data.qr_base64) {
        const nextQrSource = data.qr_base64.startsWith('data:') ? data.qr_base64 : `data:image/png;base64,${data.qr_base64}`;
        if (waQrImage.getAttribute('src') !== nextQrSource) {
            waQrImage.src = nextQrSource;
            waQrUpdated.dateTime = new Date().toISOString();
            waQrUpdated.textContent = new Intl.DateTimeFormat('id-ID', {hour: '2-digit', minute: '2-digit', second: '2-digit'}).format(new Date());
        }
        waQrImage.classList.remove('hidden');
        waQrPlaceholder.classList.add('hidden');
        waQrPanel.classList.remove('hidden');
    }

    const pairingCode = typeof data.pairing_code === 'string' ? data.pairing_code.trim() : '';
    if (/^[a-z0-9-]{4,16}$/i.test(pairingCode)) {
        waPairingCode.textContent = pairingCode;
        waPairingCodeWrap.classList.remove('hidden');
    } else {
        waPairingCode.textContent = '';
        waPairingCodeWrap.classList.add('hidden');
    }
}

if (initialWaPairing) {
    displayWaPairing(initialWaPairing);
    if (!initialWaPairing.connected) startWaQrPolling();
}

refreshWaStatus();
window.setInterval(refreshWaStatus, 10000);
</script>
@endpush
