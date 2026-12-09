<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;

class FotoAbsensiController extends Controller
{
    public function show(string $path)
    {
        abort_unless(
            preg_match('~^absensi/\d{4}/\d{2}/\d{2}/[0-9a-f-]+\.jpg$~i', $path) === 1,
            404,
        );

        $disk = Storage::disk('foto');

        // Existing rows may still point to photos stored before this disk was added.
        if (! $disk->exists($path)) {
            $disk = Storage::disk('public');
        }

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, basename($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}
