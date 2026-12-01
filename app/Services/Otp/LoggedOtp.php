<?php

namespace App\Services\Otp;

use App\Services\SignupVerification;
use Illuminate\Support\Facades\Log;

/**
 * No message gateway configured (WANGSAF_API_KEY empty). In demo mode the OTP screen shows
 * the code itself; otherwise the code only reaches the server log, for local testing.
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
