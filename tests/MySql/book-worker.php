<?php

/*
 * Satu percobaan booking di proses PHP tersendiri, untuk BookingRaceTest. Setiap worker menyalakan
 * Laravel dan membuka koneksi database, melapor "ready", lalu menunggu file "go" bersama, sehingga
 * semua worker masuk ke QueueService::book pada saat yang sama.
 * Cara pakai: php tests/MySql/book-worker.php <patient_id> <doctor_id> <Y-m-d> <barrier dir> <worker no>
 */

use App\Exceptions\QueueRuleException;
use App\Models\Doctor;
use App\Models\Patient;
use App\Services\QueueService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Tidak pernah dijalankan pada database aplikasi.
if (! str_ends_with((string) config('database.connections.mysql.database'), '_test')) {
    fwrite(STDERR, "Refusing to run outside a *_test database.\n");
    exit(2);
}

[, $patientId, $doctorId, $date, $barrier, $worker] = $argv;

$patient = Patient::findOrFail($patientId);
$doctor = Doctor::findOrFail($doctorId);
DB::select('select 1'); // koneksi sudah terbuka sebelum sinyal mulai
touch("{$barrier}/ready-{$worker}");

$deadline = microtime(true) + 60;
while (! file_exists("{$barrier}/go") && microtime(true) < $deadline) {
    usleep(200);
}

try {
    $queue = app(QueueService::class)->book($patient, $doctor, $date);
    echo json_encode(['ok' => true, 'number' => $queue->queue_number]);
} catch (QueueRuleException $e) {
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}
