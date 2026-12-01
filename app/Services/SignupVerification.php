<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\Otp\OtpChannel;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pendaftaran langkah 2/3 (Figma "Kode OTP"): akun baru dibuat setelah nomor ponsel dikonfirmasi
 * dengan kode 6 digit. Pendaftaran yang tertunda disimpan di cache dengan token acak, dipakai
 * bersama sesi web dan API Android; kata sandi disimpan dalam bentuk hash, begitu juga kodenya.
 */
class SignupVerification
{
    public const CODE_TTL = 300;

    public const RESEND_AFTER = 45;

    public const MAX_ATTEMPTS = 5;

    /** WhatsAppOtp atau LoggedOtp; class ini tidak perlu tahu yang mana (lihat AppServiceProvider). */
    public function __construct(private readonly OtpChannel $channel) {}

    /**
     * Langkah 1/3: formulir pendaftaran. Pendaftaran mandiri membuat akun pasien; akun petugas
     * dan manajer tetap diterbitkan rumah sakit.
     *
     * @return array{name: string, phone: string, password: string}
     */
    public function validated(Request $request): array
    {
        $request->merge(['phone' => Patient::normalizePhone((string) $request->input('phone'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^628\d{7,11}$/'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            'terms' => ['accepted'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.max' => 'Nama lengkap maksimal 100 karakter.',
            'phone.required' => 'Nomor ponsel wajib diisi.',
            'phone.regex' => 'Masukkan nomor ponsel yang valid, mis. 0812-3456-7890.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
            'terms.accepted' => 'Setujui Syarat & Ketentuan dan Kebijakan Privasi untuk melanjutkan.',
        ]);
        $this->ensureFree($data['phone']);

        return ['name' => $data['name'], 'phone' => $data['phone'], 'password' => $data['password']];
    }

    /**
     * Langkah 3/3: users + patients dalam satu transaksi, tidak pernah ada akun tanpa profil.
     *
     * @param  array{name: string, phone: string, password_hash: string}  $verified
     */
    public function createAccount(array $verified): User
    {
        // Nomornya bisa saja sudah dipakai orang lain selama kode masih dalam perjalanan.
        $this->ensureFree($verified['phone']);
        try {
            return DB::transaction(function () use ($verified) {
                $user = User::create([
                    'username' => $verified['phone'],
                    'password_hash' => $verified['password_hash'], // sudah dalam bentuk hash: cast di model tidak meng-hash ulang
                    'role' => UserRole::Patient,
                ]);
                Patient::create([
                    'user_id' => $user->user_id,
                    'full_name' => $verified['name'],
                    'phone_number' => Patient::formatPhone($verified['phone']),
                ]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Dua pendaftaran dengan nomor sama di waktu yang sama: users.username bersifat unik.
            throw ValidationException::withMessages(['phone' => 'Nomor ponsel sudah terdaftar. Silakan masuk.']);
        }
    }

    private function ensureFree(string $phone): void
    {
        if (Patient::whereNotNull('user_id')->wherePhone($phone)->exists() || User::where('username', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => 'Nomor ponsel sudah terdaftar. Silakan masuk.']);
        }
    }

    /** @param  array{name: string, phone: string, password: string}  $data */
    public function start(array $data): string
    {
        $token = Str::random(40);
        $this->send($token, [
            'name' => trim($data['name']),
            'phone' => $data['phone'],
            'password_hash' => Hash::make($data['password']),
        ], 'phone');

        return $token;
    }

    public function resend(string $token): void
    {
        $pending = $this->pending($token);
        if (now()->timestamp < $pending['resend_at']) {
            throw ValidationException::withMessages(['code' => 'Tunggu sebentar sebelum meminta kode baru.']);
        }
        $this->send($token, $pending, 'code');
    }

    /**
     * Memeriksa kode dan, bila benar, mengakhiri pendaftaran yang tertunda.
     *
     * @return array{name: string, phone: string, password_hash: string}
     */
    public function verify(string $token, string $code): array
    {
        $pending = $this->pending($token);
        if ($pending['attempts'] >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => 'Terlalu banyak percobaan. Minta kode baru.']);
        }
        if (now()->timestamp > $pending['expires_at']) {
            throw ValidationException::withMessages(['code' => 'Kode sudah kedaluwarsa. Minta kode baru.']);
        }
        if (! hash_equals($pending['code_hash'], $this->hash($token, $code))) {
            $pending['attempts']++;
            $this->cache()->put($this->key($token), $pending, now()->addMinutes(30));
            throw ValidationException::withMessages(['code' => "Kode OTP salah. Periksa kembali {$this->channel->inbox()} Anda."]);
        }
        $this->cache()->forget($this->key($token));

        return ['name' => $pending['name'], 'phone' => $pending['phone'], 'password_hash' => $pending['password_hash']];
    }

    /** Isi layar OTP: nomor yang disamarkan, detik sampai boleh kirim ulang, dan kode demo. */
    public function screen(string $token): array
    {
        $pending = $this->pending($token);

        return [
            'phone' => self::mask($pending['phone']),
            'resendIn' => max(0, $pending['resend_at'] - now()->timestamp),
            'expiresIn' => max(0, $pending['expires_at'] - now()->timestamp),
            'channel' => $this->channel->name(),
            // Belum ada gateway SMS: mode demo menampilkan kode di layar agar alurnya bisa dicoba.
            'demoCode' => config('hytrack.demo_controls') ? $pending['demo_code'] ?? null : null,
        ];
    }

    public function exists(?string $token): bool
    {
        return $token !== null && $this->cache()->has($this->key($token));
    }

    /** "+62 812 •••• 7890", seperti di layar OTP dan layar sukses. */
    public static function mask(string $phone): string
    {
        $digits = Patient::normalizePhone($phone);

        return '+62 '.substr($digits, 2, 3).' •••• '.substr($digits, -4);
    }

    /** Error ditempelkan pada $field: "phone" di formulir pendaftaran, "code" di layar OTP. */
    private function send(string $token, array $pending, string $field): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        // Satu pemanggilan apa pun kanalnya (polymorphism): WhatsAppOtp mengirim pesan, LoggedOtp menulis log.
        $this->channel->deliver($pending['phone'], $code, $field);
        $pending = array_merge($pending, [
            'code_hash' => $this->hash($token, $code),
            'expires_at' => now()->timestamp + self::CODE_TTL,
            'resend_at' => now()->timestamp + self::RESEND_AFTER,
            'attempts' => 0,
            'demo_code' => config('hytrack.demo_controls') ? $code : null,
        ]);
        $this->cache()->put($this->key($token), $pending, now()->addMinutes(30));
    }

    private function pending(string $token): array
    {
        return $this->cache()->get($this->key($token)) ?? throw ValidationException::withMessages([
            'code' => 'Sesi verifikasi berakhir. Silakan daftar ulang.',
        ]);
    }

    private function hash(string $token, string $code): string
    {
        return hash_hmac('sha256', $code, $token.config('app.key'));
    }

    private function cache(): Repository
    {
        return Cache::store(config('hytrack.signup_store'));
    }

    private function key(string $token): string
    {
        return 'signup:'.hash('sha256', $token);
    }
}
