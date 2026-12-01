<?php

namespace App\Enums;

enum QueueStatus: string
{
    case Booked = 'booked';
    case Waiting = 'waiting';
    case Serving = 'serving';
    case Laboratory = 'laboratory';
    case Pharmacy = 'pharmacy';
    case Completed = 'completed';
    case NoShow = 'no_show';
    case Cancelled = 'cancelled';

    /**
     * Status yang dihitung sebagai satu-satunya kunjungan aktif milik pasien.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Booked, self::Waiting, self::Serving, self::Laboratory, self::Pharmacy];
    }

    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    /** Status yang tampil ke petugas dan pasien. "Belum check-in" dan "Tidak hadir" adalah dua hal berbeda. */
    public function label(): string
    {
        return match ($this) {
            self::Booked => 'Belum check-in',
            self::Waiting => 'Sudah check-in',
            self::Serving => 'Dipanggil',
            self::Laboratory => 'Laboratorium',
            self::Pharmacy => 'Farmasi',
            self::Completed => 'Selesai',
            self::NoShow => 'Tidak hadir',
            self::Cancelled => 'Dibatalkan',
        };
    }

    /** Kunjungan hanya maju satu tahap setiap kali; tahap tidak boleh dilompati. */
    public function canBecome(self $next): bool
    {
        return in_array($next, match ($this) {
            // Booked → NoShow hanya setelah batas check-in lewat (QueueService::markNoShow).
            self::Booked => [self::Waiting, self::Cancelled, self::NoShow],
            self::Waiting => [self::Serving],
            // Figma 47:2: dokter merujuk ke layanan penunjang, mengirim resep, atau menyelesaikan
            // kunjungan; setelah layanan penunjang, dokter memutuskan lagi.
            self::Serving => [self::Laboratory, self::Pharmacy, self::Completed, self::NoShow],
            self::Laboratory => [self::Pharmacy, self::Completed],
            self::Pharmacy => [self::Completed],
            default => [],
        }, true);
    }
}
