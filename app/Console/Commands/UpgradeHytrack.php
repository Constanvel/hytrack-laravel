<?php

namespace App\Console\Commands;

use Database\Seeders\ClinicalStaffSeeder;
use Illuminate\Console\Command;

/**
 * Memperbarui database yang sudah ada tanpa menyentuh datanya: menjalankan migrasi baru, lalu
 * menambah akun ruang klinis yang belum dimiliki database demo lama. Vercel menjalankan perintah
 * ini di setiap instance baru (HYTRACK_AUTO_MIGRATE), jadi deploy tidak butuh langkah database manual.
 */
class UpgradeHytrack extends Command
{
    protected $signature = 'hytrack:upgrade';

    protected $description = 'Jalankan migrasi baru dan tambahkan akun ruang klinis demo yang belum ada';

    public function handle(): int
    {
        $this->call('migrate', ['--force' => true]);
        $this->call('db:seed', ['--class' => ClinicalStaffSeeder::class, '--force' => true]);

        return self::SUCCESS;
    }
}
