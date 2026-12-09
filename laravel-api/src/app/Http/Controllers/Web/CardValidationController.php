<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Siswa;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CardValidationController extends Controller
{
    public function show(): View
    {
        return view('kartu.cek');
    }

    public function validateCard(Request $request): View
    {
        $validated = $request->validate([
            'rfid_uid' => 'required|string|max:20',
        ]);

        $uid = strtoupper(trim($validated['rfid_uid']));
        $siswa = Siswa::query()
            ->where('rfid_uid', $uid)
            ->first(['id', 'aktif']);

        $status = match (true) {
            $siswa === null => 'not_registered',
            $siswa->aktif   => 'active',
            default         => 'inactive',
        };

        return view('kartu.cek', compact('uid', 'status'));
    }
}
