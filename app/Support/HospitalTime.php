<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Waktu disimpan dalam UTC; pasien dan petugas melihat jam lokal rumah sakit.
 * service_date adalah tanggal kalender lokal rumah sakit, disimpan sebagai teks Y-m-d.
 */
final class HospitalTime
{
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('hytrack.timezone'));
    }

    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /** Jam lokal pada satu tanggal layanan, diubah menjadi waktu UTC untuk disimpan. */
    public static function at(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse("$date $time", config('hytrack.timezone'))->utc();
    }

    public static function local(CarbonInterface $at): CarbonImmutable
    {
        return $at->toImmutable()->setTimezone(config('hytrack.timezone'));
    }

    /** "09.05" dalam jam rumah sakit, atau null. */
    public static function clock(?CarbonInterface $at): ?string
    {
        return $at ? self::local($at)->format('H.i') : null;
    }

    /** "Rabu, 4 November 2026". */
    public static function dateLabel(string $date): string
    {
        return CarbonImmutable::parse($date)->locale('id')->translatedFormat('l, j F Y');
    }
}
