<?php

namespace App\Enums;

enum PrescriptionStatus: string
{
    case Received = 'received';
    case Preparing = 'preparing';
    // Disimpan untuk data lama sebelum Figma 47:2; alur farmasi sekarang tidak berhenti di tahap ini.
    case Checking = 'checking';
    case Ready = 'ready';
    case Completed = 'completed';
    // Resep dikembalikan ke dokter penulis resep; konfirmasi baru dari dokter membukanya kembali.
    case Returned = 'returned';

    /** Figma 47:2 frames 34–37: belum diproses → diproses → siap diambil → diserahkan. */
    public function next(): ?self
    {
        return match ($this) {
            self::Received => self::Preparing,
            self::Preparing, self::Checking => self::Ready,
            self::Ready => self::Completed,
            self::Completed, self::Returned => null,
        };
    }

    /** Teks yang dibaca pasien (Figma 43:2 frame 08). */
    public function label(): string
    {
        return match ($this) {
            self::Received => 'Resep diterima',
            self::Preparing => 'Obat disiapkan',
            self::Checking => 'Pemeriksaan akhir',
            self::Ready => 'Siap diambil',
            self::Completed => 'Sudah diserahkan',
            self::Returned => 'Resep ditinjau ulang dokter',
        };
    }

    /** Teks yang dibaca petugas farmasi (Figma 47:2 frame 22). */
    public function staffLabel(): string
    {
        return match ($this) {
            self::Received => 'Belum diproses',
            self::Preparing, self::Checking => 'Diproses',
            self::Ready => 'Siap diambil',
            self::Completed => 'Diserahkan',
            self::Returned => 'Dikembalikan ke dokter',
        };
    }
}
