<?php

namespace App\Services;

use App\Enums\JourneyStage;
use App\Enums\QueueStatus;
use App\Enums\StageStatus;
use App\Models\Doctor;
use App\Models\PatientJourney;
use App\Models\Queue;

/**
 * Estimasi waktu tunggu pintar: estimasi menyesuaikan dengan lamanya pemeriksaan dokter
 * hari itu yang sebenarnya, ditambah keterlambatan yang dilaporkan dokter.
 */
class WaitEstimator
{
    /** Rata-rata lama pemeriksaan hari ini, atau nilai bawaan sampai ada pemeriksaan yang selesai. */
    public function averageServiceMinutes(int $doctorId, string $date): float
    {
        $minutes = PatientJourney::query()
            ->where('stage_order', JourneyStage::Consultation->value)
            ->where('stage_status', StageStatus::Done)
            ->whereNotNull('started_at')
            ->whereNotNull('completed_at')
            ->whereHas('queue', fn ($queue) => $queue->forDoctorOn($doctorId, $date))
            ->get(['started_at', 'completed_at'])
            ->map(fn (PatientJourney $stage) => $stage->started_at->diffInSeconds($stage->completed_at) / 60);

        return $minutes->isEmpty()
            ? (float) config('hytrack.default_service_minutes')
            : min(60.0, max(1.0, $minutes->avg()));
    }

    /** Jumlah pasien yang akan dipanggil sebelum pasien ini. */
    public function ahead(Queue $queue): int
    {
        $waiting = Queue::forDoctorOn($queue->doctor_id, $queue->service_date)
            ->where('queue_status', QueueStatus::Waiting);

        if ($queue->queue_status === QueueStatus::Waiting) {
            $waiting->where(fn ($earlier) => $earlier
                ->where('checkin_at', '<', $queue->checkin_at)
                ->orWhere(fn ($same) => $same
                    ->where('checkin_at', $queue->checkin_at)
                    ->where('queue_id', '<', $queue->queue_id)));
        }

        return $waiting->count();
    }

    /** "15–25": estimasi selalu ditampilkan sebagai rentang, bukan janji. */
    public function range(?int $minutes): ?string
    {
        return $minutes === null ? null : $minutes.'–'.($minutes + config('hytrack.wait_range_minutes'));
    }

    /**
     * Menghitung ulang estimasi tersimpan untuk semua pasien dokter ini yang belum dipanggil.
     * Dipanggil setiap kali antrean berubah, jadi last_synced_at menandai perubahan data yang nyata.
     */
    public function refresh(int $doctorId, string $date): void
    {
        $average = $this->averageServiceMinutes($doctorId, $date);
        $delay = (int) Doctor::whereKey($doctorId)->value('delay_minutes');
        $estimate = fn (int $ahead) => (int) round($ahead * $average) + $delay;

        $waiting = Queue::forDoctorOn($doctorId, $date)
            ->where('queue_status', QueueStatus::Waiting)
            ->orderBy('checkin_at')
            ->orderBy('queue_id')
            ->pluck('queue_id');

        foreach ($waiting as $position => $queueId) {
            Queue::whereKey($queueId)->update([
                'estimated_wait_minutes' => $estimate($position),
                'last_synced_at' => now(),
            ]);
        }

        // Belum check-in: mereka akan masuk di ujung antrean saat ini.
        Queue::forDoctorOn($doctorId, $date)
            ->where('queue_status', QueueStatus::Booked)
            ->update([
                'estimated_wait_minutes' => $estimate($waiting->count()),
                'last_synced_at' => now(),
            ]);
    }
}
