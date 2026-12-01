<?php

namespace App\Enums;

enum UserRole: string
{
    case Patient = 'patient';
    case Staff = 'staff';
    case Manager = 'manager';

    /** Halaman pertama setelah login. */
    public function home(): string
    {
        return match ($this) {
            self::Patient => '/',
            self::Staff => '/petugas',
            self::Manager => '/manajemen',
        };
    }

    /** Apakah halaman ini milik area role tersebut, agar URL tujuan lama tidak berujung di halaman 403. */
    public function owns(string $path): bool
    {
        $area = fn (string $home) => $path === $home || str_starts_with($path, $home.'/');

        return match ($this) {
            self::Patient => ! $area('/petugas') && ! $area('/manajemen'),
            default => $area($this->home()),
        };
    }
}
