<?php

namespace App\Services\Otp;

use App\Services\SignupVerification;
use Illuminate\Support\Facades\Log;

/**
 * Implementasi OtpChannel saat belum ada gateway pesan (WANGSAF_API_KEY kosong). Di mode demo
 * layar OTP menampilkan kodenya sendiri; selain itu kode hanya masuk ke log server, untuk uji lokal.
 */
class LoggedOtp implements OtpChannel
{
    public function name(): string
    {
        return 'SMS';
    }

    public function inbox(): string
    {
        return 'SMS';
    }

    public function deliver(string $phone, string $code, string $field): void
    {
        if (! config('hytrack.demo_controls')) {
            Log::info('Kode OTP pendaftaran', ['phone' => SignupVerification::mask($phone), 'code' => $code]);
        }
    }
}
