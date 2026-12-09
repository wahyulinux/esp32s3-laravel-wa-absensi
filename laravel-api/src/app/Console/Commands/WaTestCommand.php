<?php

namespace App\Console\Commands;

use App\Services\WaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WaTestCommand extends Command
{
    protected $signature = 'wa:test {nomor} {--gambar= : Path foto JPEG yang dapat dibaca container}';

    protected $description = 'Kirim pesan teks dan foto uji melalui driver WhatsApp aktif';

    public function handle(WaService $wa): int
    {
        $number = (string) $this->argument('nomor');
        $message = 'Tes WhatsApp dari Sistem Absensi SMKS Nurul Amalia.';

        if (! $wa->send($number, $message)) {
            $this->error('Pengiriman pesan teks gagal.');

            return self::FAILURE;
        }

        $this->info('Pesan teks berhasil dikirim.');

        $imageInput = $this->option('gambar');
        if (! is_string($imageInput) || $imageInput === '') {
            return self::SUCCESS;
        }

        [$photoPath, $temporary] = $this->resolvePhoto($imageInput);

        if ($photoPath === null) {
            $this->error('Foto tidak dapat dibaca dari disk foto atau path yang diberikan.');

            return self::FAILURE;
        }

        try {
            $sent = $wa->sendImage($number, 'Foto uji dari Sistem Absensi SMKS Nurul Amalia.', $photoPath);
        } finally {
            if ($temporary) {
                Storage::disk('foto')->delete($photoPath);
            }
        }

        if (! $sent) {
            $this->error('Pengiriman foto gagal.');

            return self::FAILURE;
        }

        $this->info('Foto uji berhasil dikirim.');

        return self::SUCCESS;
    }

    /** @return array{0: string|null, 1: bool} */
    private function resolvePhoto(string $input): array
    {
        $disk = Storage::disk('foto');

        if ($disk->exists($input)) {
            return [$input, false];
        }

        $root = realpath((string) config('filesystems.disks.foto.root'));
        $absolute = realpath($input);

        if ($root !== false && $absolute !== false && str_starts_with($absolute, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            $relative = str_replace('\\', '/', substr($absolute, strlen(rtrim($root, DIRECTORY_SEPARATOR)) + 1));

            if ($disk->exists($relative)) {
                return [$relative, false];
            }
        }

        if (! is_file($input) || ! is_readable($input)) {
            return [null, false];
        }

        $maxPhotoBytes = (int) config('services.absensi_photo.max_bytes', 5242880);
        $size = filesize($input);

        if ($size === false || $size > $maxPhotoBytes) {
            $this->error('Ukuran foto uji melebihi batas maksimal.');

            return [null, false];
        }

        $contents = file_get_contents($input);

        if ($contents === false || substr($contents, 0, 2) !== "\xFF\xD8") {
            $this->error('File uji harus berupa JPEG.');

            return [null, false];
        }

        $temporaryPath = 'wa-test/'.Str::uuid().'.jpg';
        $disk->put($temporaryPath, $contents);

        return [$temporaryPath, true];
    }
}
