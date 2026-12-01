<?php

namespace App\Http\Controllers;

use App\Models\Polyclinic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * CRUD data master poliklinik di dasbor petugas ("Data poliklinik").
 * Bagian Read adalah daftar di StaffController@index; route ini dilindungi auth + role:staff.
 */
class PolyclinicController extends Controller
{
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $clinic = Polyclinic::create($this->validated($request));

        return $this->done("Poliklinik {$clinic->polyclinic_name} ditambahkan.");
    }

    public function update(Request $request, Polyclinic $polyclinic): RedirectResponse|JsonResponse
    {
        $polyclinic->update($this->validated($request, $polyclinic));

        return $this->done("Poliklinik {$polyclinic->polyclinic_name} diperbarui.");
    }

    /**
     * Mengarsipkan poliklinik, walaupun masih dipakai: poli hilang dari daftar dan pemesanan,
     * tetapi dokter dan antrean tetap terhubung, sehingga riwayat kunjungan tidak hilang.
     * Antrean yang masih berjalan tetap tampil di dasbor sampai petugas menyelesaikannya.
     */
    public function destroy(Polyclinic $polyclinic): RedirectResponse|JsonResponse
    {
        $ongoing = $polyclinic->queues()->ongoing()->count();
        $polyclinic->delete();

        return $this->done("Poliklinik {$polyclinic->polyclinic_name} dihapus dari daftar. Riwayat antreannya tetap tersimpan."
            .($ongoing ? " {$ongoing} antrean yang masih berjalan tetap bisa diselesaikan di dashboard." : ''));
    }

    /** @return array{polyclinic_name: string, room_location: ?string} */
    private function validated(Request $request, ?Polyclinic $current = null): array
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'room' => trim((string) $request->input('room')) ?: null,
        ]);
        $data = $request->validate([
            'name' => [
                'required', 'string', 'min:3', 'max:100',
                // Poliklinik yang diarsipkan membebaskan namanya untuk poliklinik baru.
                Rule::unique('polyclinics', 'polyclinic_name')->ignore($current?->polyclinic_id, 'polyclinic_id')->whereNull('archived_at'),
            ],
            'room' => ['nullable', 'string', 'max:100'],
        ], [], ['name' => 'nama poliklinik', 'room' => 'lokasi ruangan']);

        return ['polyclinic_name' => $data['name'], 'room_location' => $data['room']];
    }
}
