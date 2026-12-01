<?php

namespace App\Support;

use App\Enums\QueueStatus;
use App\Exceptions\QueueRuleException;
use App\Models\Queue;

/**
 * Isi QR check-in: "HT1.<id antrean>.<tanggal layanan>.<tanda tangan>". Tanda tangan (HMAC
 * dengan app key) mencegah orang mencetak QR untuk tiket lain; tanggal mengikat kode ke satu
 * kunjungan. Nomor manual ("HT-000027") sengaja tidak ditandatangani, karena dibacakan orang
 * di meja check-in.
 */
final class CheckInTicket
{
    public static function payload(Queue $queue): string
    {
        $date = str_replace('-', '', $queue->service_date);

        return "HT1.{$queue->queue_id}.{$date}.".self::sign($queue->queue_id, $date);
    }

    /**
     * Tiket di balik QR yang dipindai atau nomor yang diketik, bila bisa check-in hari ini.
     *
     * @throws QueueRuleException berisi alasan yang ditampilkan ke petugas
     */
    public static function resolve(string $code): Queue
    {
        $queue = self::identify($code);

        $message = match (true) {
            $queue->queue_status === QueueStatus::NoShow => 'Tiket ditandai tidak hadir dan tidak dapat dipakai lagi.',
            $queue->queue_status !== QueueStatus::Booked => "Tiket {$queue->queue_number} sudah check-in pukul ".HospitalTime::clock($queue->checkin_at).'.',
            default => null,
        };
        if ($message) {
            throw new QueueRuleException($message);
        }

        return $queue;
    }

    /** Cara tiket dikenali, disimpan sebagai queues.checkin_method. */
    public static function method(string $code): string
    {
        return str_starts_with(trim($code), 'HT1.') ? 'qr' : 'code';
    }

    /**
     * Tiket kunjungan hari ini di balik QR atau nomor yang diketik, apa pun progresnya, agar
     * pindaian kedua bisa menampilkan "Sudah check-in" dengan jam aslinya. Tiket tidak valid,
     * dibatalkan, dan salah tanggal ditolak.
     *
     * @throws QueueRuleException berisi alasan yang ditampilkan ke petugas
     */
    public static function identify(string $code): Queue
    {
        $code = trim($code);

        if (preg_match('/^HT1\.(\d{1,9})\.(\d{8})\.([0-9a-f]{20})$/', $code, $qr)) {
            if (! hash_equals(self::sign((int) $qr[1], $qr[2]), $qr[3])) {
                throw new QueueRuleException('QR tidak valid. Minta pasien membuka ulang tiket di aplikasi.');
            }
            $queue = Queue::find((int) $qr[1]);
            // QR dari booking lama dengan id tiket yang sama tidak mungkin ada, tetapi tetap diperiksa ketat.
            if ($queue && str_replace('-', '', $queue->service_date) !== $qr[2]) {
                throw new QueueRuleException('QR tidak sesuai dengan sesi kunjungan.');
            }
        } elseif (preg_match('/^HT-?\d{1,9}$/i', $code)) {
            $queue = Queue::findByCheckInCode($code);
        } else {
            throw new QueueRuleException('Kode tidak dikenali. Pindai QR tiket HyTrack atau ketik nomor check-in.');
        }

        if (! $queue) {
            throw new QueueRuleException('Nomor check-in tidak ditemukan.');
        }

        $today = HospitalTime::today();
        $message = match (true) {
            $queue->queue_status === QueueStatus::Cancelled => 'Booking ini sudah dibatalkan'
                .($queue->cancel_reason ? " ({$queue->cancel_reason})" : '').' dan tidak dapat dipakai check-in.',
            $queue->service_date < $today => 'Tiket sudah kedaluwarsa. Tanggal kunjungannya '.HospitalTime::dateLabel($queue->service_date).'.',
            $queue->service_date > $today => 'Tiket untuk '.HospitalTime::dateLabel($queue->service_date).'. Check-in dibuka pada tanggal tersebut.',
            default => null,
        };
        if ($message) {
            throw new QueueRuleException($message);
        }

        return $queue;
    }

    /**
     * Yang diperiksa petugas sebelum konfirmasi: hanya yang perlu untuk mencocokkan orang di
     * meja. Relasi patient, doctor, polyclinic, dan checkedInBy harus sudah dimuat.
     */
    public static function summary(Queue $queue): array
    {
        return [
            // booked: boleh dikonfirmasi · checked_in: sudah tercatat · no_show: tidak bisa dipakai
            'state' => match ($queue->queue_status) {
                QueueStatus::Booked => 'booked',
                QueueStatus::NoShow => 'no_show',
                default => 'checked_in',
            },
            'checkedInAt' => HospitalTime::clock($queue->checkin_at),
            'checkedInBy' => $queue->checkedInBy?->full_name,
            'code' => $queue->checkInCode(),
            'name' => $queue->patient->full_name,
            'ticket' => $queue->queue_number,
            'clinic' => $queue->polyclinic->polyclinic_name,
            'doctor' => $queue->doctor->doctor_name,
            'schedule' => $queue->doctor->scheduleLabel().($queue->polyclinic->room_location
                ? ' · '.explode(' · ', $queue->polyclinic->room_location)[0] : ''),
            'date' => HospitalTime::dateLabel($queue->service_date),
            'deadline' => HospitalTime::clock($queue->checkin_deadline),
        ];
    }

    private static function sign(int $id, string $date): string
    {
        return substr(hash_hmac('sha256', "checkin|{$id}|{$date}", config('app.key')), 0, 20);
    }
}
