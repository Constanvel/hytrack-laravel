<?php

namespace App\Http\Controllers;

use App\Models\Staff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

abstract class Controller
{
    /**
     * Hasil aksi petugas: web mendapat pesan flash lalu kembali ke halaman sebelumnya, aplikasi
     * Android (routes/api.php, controller yang sama) mendapat pesan dalam bentuk JSON.
     */
    protected function done(string $message): RedirectResponse|JsonResponse
    {
        if (request()->is('api/*')) {
            return response()->json(['message' => $message]);
        }
        Inertia::flash('status', $message);

        return back();
    }

    /**
     * Setiap aksi petugas yang dicatat harus menyebut petugasnya; akun tanpa profil petugas
     * tidak boleh beraksi. $room membatasi aksi pada satu ruangan (Staff::DOCTOR, SUPPORT, PHARMACY).
     */
    protected function staff(Request $request, ?string $room = null): Staff
    {
        $staff = $request->user()->staff ?? abort(403, 'Akun ini tidak terdaftar sebagai petugas.');
        abort_if($room && $staff->room() !== $room, 403, match ($room) {
            Staff::DOCTOR => 'Hanya dokter pemeriksa yang dapat mengonfirmasi pemeriksaan dan resep.',
            Staff::SUPPORT => 'Tindakan ini hanya untuk petugas penunjang.',
            Staff::PHARMACY => 'Tindakan ini hanya untuk petugas farmasi.',
            default => 'Akses ditolak.',
        });

        return $staff;
    }
}
