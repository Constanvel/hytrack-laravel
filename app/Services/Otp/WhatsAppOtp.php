<?php

namespace App\Services\Otp;

use App\Services\SignupVerification;
use App\Services\WhatsApp;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** The OTP goes out by WhatsApp through Wangsaf, at most SENDS_PER_HOUR codes per number. */
class WhatsAppOtp implements OtpChannel
{
    /** So nobody can drain the Wangsaf quota by asking for codes over and over. */
    private const SENDS_PER_HOUR = 5;

    public function __construct(private readonly WhatsApp $whatsapp) {}

    public function name(): string
    {
        return 'WhatsApp';
    }

    public function inbox(): string
    {
        return 'pesan WhatsApp';
    }

    public function deliver(string $phone, string $code, string $field): void
    {
        $limit = 'signup-otp:'.$phone;
        if (RateLimiter::tooManyAttempts($limit, self::SENDS_PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($limit) / 60);
            throw ValidationException::withMessages([$field => "Terlalu banyak permintaan kode untuk nomor ini. Coba lagi dalam {$minutes} menit."]);
        }
        RateLimiter::hit($limit, 3600);

        $message = "Kode OTP HyTrack: {$code}\n\nBerlaku ".(SignupVerification::CODE_TTL / 60).' menit. '
            .'Jangan berikan kode ini kepada siapa pun, termasuk petugas rumah sakit.';
        if (! $this->whatsapp->send($phone, $message)) {
            throw ValidationException::withMessages([$field => 'Kode OTP gagal dikirim ke WhatsApp '.SignupVerification::mask($phone)
                .'. Pastikan nomor ini aktif di WhatsApp, lalu coba lagi.']);
        }
    }
}
