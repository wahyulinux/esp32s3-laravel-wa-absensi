<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\CardValidationController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\ExportController;
use App\Http\Controllers\Web\RfidLogController;
use App\Http\Controllers\Web\SettingController;
use App\Http\Controllers\Web\WebAbsensiController;
use App\Http\Controllers\Web\WebJurusanController;
use App\Http\Controllers\Web\WebKelasController;
use App\Http\Controllers\Web\WebPenggunaController;
use App\Http\Controllers\Web\WebSiswaController;
use App\Http\Controllers\Web\WaGatewayController;
use App\Http\Controllers\FotoAbsensiController;
use Illuminate\Support\Facades\Route;

// ── Autentikasi ──────────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login',  [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.attempt');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ── Publik (tanpa login) ─────────────────────────────────────────────────
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/dashboard/stats',   [DashboardController::class, 'stats'])->name('dashboard.stats');
Route::get('/dashboard/feed',    [DashboardController::class, 'feed'])->name('dashboard.feed');
Route::get('/dashboard/devices', [DashboardController::class, 'devices'])->name('dashboard.devices');
Route::get('/cek-kartu', [CardValidationController::class, 'show'])->name('kartu.check');
Route::get('/cek-kartu/scan-terbaru', [CardValidationController::class, 'latestScan'])
    ->middleware('throttle:120,1')
    ->name('kartu.latest-scan');
Route::post('/cek-kartu', [CardValidationController::class, 'validateCard'])
    ->middleware('throttle:30,1')
    ->name('kartu.validate');

Route::prefix('absensi')->name('absensi.')->group(function () {
    Route::get('/hari-ini', [WebAbsensiController::class, 'hariIni'])->name('hari-ini');
    Route::get('/rekap',    [WebAbsensiController::class, 'rekap'])->name('rekap');
});

// ── Operator & Admin ─────────────────────────────────────────────────────
Route::middleware('auth')->group(function () {
    Route::post('/cek-kartu/mode', [CardValidationController::class, 'setDeviceMode'])
        ->name('kartu.mode');

    Route::get('/absensi/foto/{path}', [FotoAbsensiController::class, 'show'])
        ->where('path', '.*')
        ->name('absensi.foto.show');

    Route::get('/absensi/export', [ExportController::class, 'absensi'])->name('absensi.export');

    Route::resource('siswa', WebSiswaController::class)->except(['show', 'destroy']);
    Route::get('/siswa-kartu-massal', [WebSiswaController::class, 'kartuMassal'])->name('siswa.kartu-massal');
    Route::get('/siswa/{siswa}/kartu', [WebSiswaController::class, 'kartu'])->name('siswa.kartu');

    Route::resource('jurusan', WebJurusanController::class)->except(['show', 'destroy']);
    Route::resource('kelas', WebKelasController::class)
        ->parameters(['kelas' => 'kelas'])
        ->except(['show', 'destroy']);

    Route::get('/rfid-log',      [RfidLogController::class, 'index'])->name('rfid-log.index');
    Route::get('/rfid-log/feed', [RfidLogController::class, 'feed'])->name('rfid-log.feed');
});

// ── Khusus Admin ─────────────────────────────────────────────────────────
Route::middleware(['auth', 'admin'])->group(function () {
    Route::resource('siswa', WebSiswaController::class)->only(['destroy']);
    Route::resource('jurusan', WebJurusanController::class)->only(['destroy']);
    Route::resource('kelas', WebKelasController::class)
        ->parameters(['kelas' => 'kelas'])
        ->only(['destroy']);

    Route::resource('pengguna', WebPenggunaController::class)->except(['show']);

    Route::get('/pengaturan',  [SettingController::class, 'edit'])->name('pengaturan.edit');
    Route::put('/pengaturan',  [SettingController::class, 'update'])->name('pengaturan.update');

    Route::get('/wa-gateway', [WaGatewayController::class, 'index'])->name('wa-gateway.index');
    Route::get('/wa-gateway/status', [WaGatewayController::class, 'status'])->name('wa-gateway.status');
    Route::post('/wa-gateway/pairing', [WaGatewayController::class, 'pairing'])->name('wa-gateway.pairing');
    Route::post('/wa-gateway/disconnect', [WaGatewayController::class, 'disconnect'])->name('wa-gateway.disconnect');
});
