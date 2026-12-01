<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * INHERITANCE (pewarisan) dan ABSTRACTION (abstraksi): class induk untuk semua API luar yang
 * dipanggil HyTrack. Kesamaan mereka ditulis sekali di sini: pengaturan di config/services.php
 * ("services.<nama>.*"), API key yang hanya ada di environment server, request JSON yang membawa
 * key itu di header, dan timeout pendek agar gateway yang lambat tidak menahan halaman.
 * Class anak (WhatsApp, GeminiChat) cukup menambahkan apa yang mereka kirim.
 * Class ini abstract, jadi tidak bisa dibuat object-nya langsung dengan new HttpGateway.
 */
abstract class HttpGateway
{
    /** Nama blok di config/services.php, mis. "wangsaf". Wajib diisi class anak. */
    abstract protected function service(): string;

    /** Nama header yang membawa API key. Wajib diisi class anak. */
    abstract protected function keyHeader(): string;

    /** Mati sampai key diisi, jadi aplikasi tetap berjalan tanpa gateway. */
    public function enabled(): bool
    {
        return $this->key() !== '';
    }

    /** Di-trim: nilai yang ditempel ke pengaturan hosting sering berakhiran baris baru (enter). */
    protected function setting(string $name): string
    {
        return trim((string) config("services.{$this->service()}.{$name}"));
    }

    protected function key(): string
    {
        return $this->setting('key');
    }

    protected function request(int $timeoutSeconds): PendingRequest
    {
        return Http::acceptJson()
            ->withHeader($this->keyHeader(), $this->key())
            ->connectTimeout(3)
            ->timeout($timeoutSeconds);
    }
}
