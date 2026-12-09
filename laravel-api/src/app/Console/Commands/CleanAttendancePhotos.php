<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanAttendancePhotos extends Command
{
    protected $signature = 'foto:bersihkan {--hari= : Hapus foto absensi yang lebih lama dari jumlah hari ini}';

    protected $description = 'Hapus foto absensi lama dari disk foto';

    public function handle(): int
    {
        $days = $this->option('hari');

        if ($days === null) {
            $this->comment('Tidak ada foto yang dihapus. Berikan --hari=N untuk menjalankan pembersihan.');

            return self::SUCCESS;
        }

        if (filter_var($days, FILTER_VALIDATE_INT) === false || (int) $days < 1) {
            $this->error('Nilai --hari harus bilangan bulat lebih besar dari 0.');

            return self::FAILURE;
        }

        $disk = Storage::disk('foto');
        $disk->makeDirectory('absensi');
        $cutoff = CarbonImmutable::today()->subDays((int) $days);
        $paths = [];

        foreach ($disk->allFiles('absensi') as $path) {
            if (preg_match('~^absensi/(\d{4}/\d{2}/\d{2})/[0-9a-f-]+\.jpg$~i', $path, $matches) !== 1) {
                continue;
            }

            $photoDate = CarbonImmutable::createFromFormat('!Y/m/d', $matches[1]);

            if ($photoDate !== false && $photoDate->lt($cutoff)) {
                $paths[] = $path;
            }
        }

        if ($paths !== []) {
            $disk->delete($paths);
        }

        $this->info(count($paths).' foto dihapus; batas tanggal: '.$cutoff->toDateString().'.');

        return self::SUCCESS;
    }
}
