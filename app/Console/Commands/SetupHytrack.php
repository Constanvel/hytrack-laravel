<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Doctor;
use App\Models\Polyclinic;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Data minimum untuk database baru (produksi), sebagai pengganti seeder demo: poliklinik
 * dan jadwal dokter bila belum ada, serta satu akun petugas yang kata sandinya diketik
 * operator (tidak pernah disimpan di kode, riwayat terminal, atau environment).
 * Aman dijalankan ulang: poliklinik, dokter, dan akun yang sudah ada tidak diubah.
 */
class SetupHytrack extends Command
{
    protected $signature = 'hytrack:setup
        {--staff= : Nama pengguna akun petugas yang dibuat (kosongkan untuk melewati)}
        {--manager= : Nama pengguna akun manajemen (analitik layanan) yang dibuat}
        {--name= : Nama lengkap pemilik akun}';

    protected $description = 'Isi data awal HyTrack (poliklinik, dokter) dan buat akun petugas atau manajemen tanpa sandi demo';

    public function handle(): int
    {
        $this->line('Database: '.DB::connection()->getDriverName().' · '.DB::connection()->getDatabaseName());

        $this->clinics();
        if (($manager = $this->option('manager')) !== null) {
            return $this->account(strtolower(trim($manager)), UserRole::Manager);
        }
        $username = $this->option('staff') ?? text('Nama pengguna petugas (kosongkan untuk melewati)', default: '');

        return $username === '' ? self::SUCCESS : $this->account(strtolower(trim($username)), UserRole::Staff);
    }

    private function clinics(): void
    {
        // Poliklinik yang diarsipkan ikut dihitung: database yang semua polinya dihapus bukan database baru.
        if (Polyclinic::withTrashed()->exists()) {
            $this->info('Poliklinik sudah ada ('.Polyclinic::withTrashed()->count().'), tidak diubah.');

            return;
        }

        DB::transaction(function () {
            $schedule = [
                ['Penyakit Dalam', 'Ruang A-204 · Gedung A, lantai 2', [
                    ['dr. Rina Kusuma, Sp.PD', '09:00', '12:00'],
                    ['dr. Budi Santoso, Sp.PD', '13:00', '16:00'],
                ]],
                ['Jantung', 'Ruang A-210 · Gedung A, lantai 2', [['dr. Maya Pratiwi, Sp.JP', '08:00', '11:00']]],
                ['Anak', 'Ruang B-105 · Gedung B, lantai 1', [['dr. Andi Wirawan, Sp.A', '10:00', '13:00']]],
            ];
            foreach ($schedule as [$name, $room, $doctors]) {
                $clinic = Polyclinic::create(['polyclinic_name' => $name, 'room_location' => $room]);
                foreach ($doctors as [$doctor, $start, $end]) {
                    Doctor::create([
                        'polyclinic_id' => $clinic->polyclinic_id,
                        'doctor_name' => $doctor,
                        'schedule_start' => "$start:00",
                        'schedule_end' => "$end:00",
                        'availability_status' => Doctor::AVAILABLE,
                    ]);
                }
            }
        });
        $this->info('Dibuat: '.Polyclinic::count().' poliklinik, '.Doctor::count().' dokter.');
    }

    /** Akun petugas atau manajer; keduanya masuk lewat /masuk/internal dan punya profil petugas. */
    private function account(string $username, UserRole $role): int
    {
        $label = $role === UserRole::Manager ? 'manajemen' : 'petugas';
        if (! preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
            $this->error('Nama pengguna 3–50 karakter: huruf kecil, angka, titik, garis bawah, atau tanda hubung.');

            return self::FAILURE;
        }
        if (User::where('username', $username)->exists()) {
            $this->info("Akun {$username} sudah ada, tidak diubah.");

            return self::SUCCESS;
        }

        $name = $this->option('name') ?? text("Nama lengkap pemilik akun {$label}", required: true);
        // Input tersembunyi tidak berfungsi di semua terminal Windows, jadi kata sandi juga bisa
        // diambil dari HYTRACK_STAFF_PASSWORD yang diset hanya untuk terminal ini (mis. Read-Host -AsSecureString).
        $secret = getenv('HYTRACK_STAFF_PASSWORD') ?: null;
        if ($secret === null) {
            $secret = password("Kata sandi {$label} (min. 10 karakter, tidak ditampilkan)", required: true);
            if (password('Ulangi kata sandi', required: true) !== $secret) {
                $this->error('Kata sandi tidak sama. Tidak ada akun yang dibuat.');

                return self::FAILURE;
            }
        }
        if (mb_strlen($secret) < 10) {
            $this->error('Kata sandi minimal 10 karakter. Tidak ada akun yang dibuat.');

            return self::FAILURE;
        }

        DB::transaction(fn () => Staff::create([
            'user_id' => User::create([
                'username' => $username,
                'password_hash' => Hash::make($secret),
                'role' => $role,
            ])->user_id,
            'full_name' => trim($name),
            'work_unit' => $role === UserRole::Manager ? 'Manajemen operasional' : 'Pendaftaran rawat jalan',
        ]));
        $this->info("Akun {$label} {$username} dibuat. Masuk di /masuk/internal.");

        return self::SUCCESS;
    }
}
