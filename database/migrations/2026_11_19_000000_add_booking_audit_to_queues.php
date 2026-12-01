<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak audit operasional langsung di tiketnya, sehingga satu baris di `queues` menjawab
 * "siapa yang booking, siapa yang mengonfirmasi kedatangan, siapa yang membatalkan dan kenapa".
 * Hanya menambah: setiap kolom baru boleh null dan data yang sudah ada tetap berfungsi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('queues', function (Blueprint $table) {
            $table->dateTime('booked_at')->nullable()->after('queue_status');
            // Diisi saat petugas membuatkan booking untuk pasien datang langsung; null bila pasien booking di aplikasi.
            $table->unsignedInteger('booked_by_staff_id')->nullable()->after('booked_at');
            // Petugas yang mengonfirmasi kedatangan, dan caranya: qr | code (nomor diketik).
            $table->unsignedInteger('checkin_by_staff_id')->nullable()->after('checkin_at');
            $table->string('checkin_method', 20)->nullable()->after('checkin_by_staff_id');
            $table->dateTime('no_show_at')->nullable()->after('called_count');
            $table->unsignedInteger('no_show_by_staff_id')->nullable()->after('no_show_at');
            $table->dateTime('cancelled_at')->nullable()->after('no_show_by_staff_id');
            // Null dengan cancelled_at terisi berarti pasien sendiri yang membatalkan.
            $table->unsignedInteger('cancelled_by_staff_id')->nullable()->after('cancelled_at');
            $table->string('cancel_reason')->nullable()->after('cancelled_by_staff_id');

            $table->foreign('booked_by_staff_id')->references('staff_id')->on('staff')->restrictOnDelete();
            $table->foreign('checkin_by_staff_id')->references('staff_id')->on('staff')->restrictOnDelete();
            $table->foreign('no_show_by_staff_id')->references('staff_id')->on('staff')->restrictOnDelete();
            $table->foreign('cancelled_by_staff_id')->references('staff_id')->on('staff')->restrictOnDelete();
            $table->index(['service_date', 'polyclinic_id']);
        });

        // Mengisi data check-in lama (sebelum migrasi ini) dari tahap check-in.
        $checkIns = DB::table('patient_journeys')
            ->where('stage_order', 1)
            ->whereNotNull('updated_by_staff_id')
            ->pluck('updated_by_staff_id', 'queue_id');

        foreach ($checkIns as $queueId => $staffId) {
            DB::table('queues')->where('queue_id', $queueId)->whereNotNull('checkin_at')
                ->whereNull('checkin_by_staff_id')
                ->update(['checkin_by_staff_id' => $staffId]);
        }
    }

    public function down(): void
    {
        Schema::table('queues', function (Blueprint $table) {
            $table->dropForeign(['booked_by_staff_id']);
            $table->dropForeign(['checkin_by_staff_id']);
            $table->dropForeign(['no_show_by_staff_id']);
            $table->dropForeign(['cancelled_by_staff_id']);
            $table->dropIndex(['service_date', 'polyclinic_id']);
            $table->dropColumn([
                'booked_at', 'booked_by_staff_id', 'checkin_by_staff_id', 'checkin_method',
                'no_show_at', 'no_show_by_staff_id', 'cancelled_at', 'cancelled_by_staff_id', 'cancel_reason',
            ]);
        });
    }
};
