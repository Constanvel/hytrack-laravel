<?php

namespace App\Services\Otp;

/**
 * How a sign-up OTP reaches the patient. SignupVerification only talks to this contract;
 * AppServiceProvider picks the implementation: WhatsAppOtp once WANGSAF_API_KEY is set,
 * LoggedOtp (no gateway yet) otherwise.
 */
interface OtpChannel
{
    /** Shown on the OTP screen: "WhatsApp" or "SMS". */
    public function name(): string;

    /** Where the patient should look for the code, as in "Periksa kembali {inbox} Anda". */
    public function inbox(): string;

    /** Delivers the code, or throws a ValidationException on $field ("phone" or "code"). */
    public function deliver(string $phone, string $code, string $field): void;
}
