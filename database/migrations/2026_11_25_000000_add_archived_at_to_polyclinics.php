<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Hapus" poliklinik berarti mengarsipkannya: poli hilang dari daftar dan pemesanan, sementara
 * dokternya dan semua antrean tetap menunjuk ke sana, sehingga riwayat kunjungan dan laporan tetap utuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polyclinics', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('polyclinics', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};
