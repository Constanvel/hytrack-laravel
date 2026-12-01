<?php

namespace App\Services\Otp;

/**
 * POLYMORPHISM (banyak bentuk) lewat interface: kontrak cara kode OTP pendaftaran sampai ke
 * pasien. SignupVerification hanya mengenal kontrak ini; AppServiceProvider memilih
 * implementasinya: WhatsAppOtp bila WANGSAF_API_KEY diisi, LoggedOtp (belum ada gateway) bila tidak.
 */
interface OtpChannel
{
    /** Nama kanal yang tampil di layar OTP: "WhatsApp" atau "SMS". */
    public function name(): string;

    /** Tempat pasien mencari kodenya, seperti pada kalimat "Periksa kembali {inbox} Anda". */
    public function inbox(): string;

    /** Mengirim kode, atau melempar ValidationException pada $field ("phone" atau "code"). */
    public function deliver(string $phone, string $code, string $field): void;
}
