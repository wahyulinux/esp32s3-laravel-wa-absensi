<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Absensi extends Model
{
    protected $table = 'absensi';

    protected $fillable = [
        'siswa_id',
        'device_id',
        'tanggal',
        'waktu_masuk',
        'foto_masuk',
        'waktu_keluar',
        'foto_keluar',
    ];

    protected $casts = [
        'tanggal'      => 'date',
        'waktu_masuk'  => 'datetime',
        'waktu_keluar' => 'datetime',
    ];

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }

    public function getFotoMasukUrlAttribute(): ?string
    {
        return $this->foto_masuk
            ? route('absensi.foto.show', ['path' => $this->foto_masuk])
            : null;
    }

    public function getFotoKeluarUrlAttribute(): ?string
    {
        return $this->foto_keluar
            ? route('absensi.foto.show', ['path' => $this->foto_keluar])
            : null;
    }
}
