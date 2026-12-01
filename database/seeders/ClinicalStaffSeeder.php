<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Doctor;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Ruangan Figma 47:2: akun dokter dr. Rina, seorang analis laboratorium, dan seorang apoteker.
 * Bila dijalankan sendiri, seeder ini menambahkan mereka ke database demo lama yang belum punya,
 * jadi demo yang sudah di-deploy mendapatkannya tanpa seeding ulang. Username yang sudah ada tidak disentuh.
 */
class ClinicalStaffSeeder extends Seeder
{
    public function run(): void
    {
        $rina = Doctor::with('polyclinic')->where('doctor_name', 'dr. Rina Kusuma, Sp.PD')->first();

        // Hanya database demo (yang punya akun meja dina) yang mendapat akun dengan kata sandi demo.
        if ($rina && User::where('username', 'dina')->exists()) {
            $this->accounts($rina);
        }
    }

    /** @return array{?Staff, ?Staff, ?Staff} null bila username-nya sudah dipakai */
    public function accounts(Doctor $rina): array
    {
        $password = null;
        $staff = function (string $username, string $name, string $unit, ?int $doctorId = null) use (&$password) {
            if (User::where('username', $username)->exists()) {
                return null;
            }
            $password ??= Hash::make(config('hytrack.demo_password'));

            return DB::transaction(fn () => Staff::create([
                'user_id' => User::create(['username' => $username, 'password_hash' => $password, 'role' => UserRole::Staff])->user_id,
                'full_name' => $name,
                'work_unit' => $unit,
                'doctor_id' => $doctorId,
            ]));
        };

        return [
            $staff('rina', $rina->doctor_name, $rina->polyclinic->polyclinic_name, $rina->doctor_id),
            $staff('rani', 'Rani', 'Laboratorium'),
            $staff('dinda', 'Apt. Dinda', 'Farmasi'),
        ];
    }
}
