<?php

namespace App\Providers;

use App\Contracts\WaGatewayInterface;
use App\Models\Setting;
use App\Services\Wa\EvolutionDriver;
use App\Services\Wa\LegacyBaileysDriver;
use InvalidArgumentException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(WaGatewayInterface::class, function () {
            return match (config('services.wa.driver', 'evolution')) {
                'evolution' => app(EvolutionDriver::class),
                'legacy-baileys' => app(LegacyBaileysDriver::class),
                default => throw new InvalidArgumentException('WA_DRIVER must be evolution or legacy-baileys.'),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Blade::if('admin', fn () => (bool) auth()->user()?->isAdmin());

        View::composer('*', function ($view) {
            try {
                $view->with('namaSekolah', Setting::get('nama_sekolah', 'Sistem Absensi'));
            } catch (\Throwable) {
                $view->with('namaSekolah', 'Sistem Absensi');
            }
        });
    }
}
