<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\CompanionInvitations;
use App\Services\SignupVerification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Login', [
            // Hanya tampil di mode demo, karena akun hasil seeder memang untuk dipakai bersama.
            'demoAccounts' => config('hytrack.demo_controls')
                ? 'Akun demo — pasien: 0812-5550-0842 · pendamping: 0812-5550-0843 · kata sandi: '.config('hytrack.demo_password')
                : null,
        ]);
    }

    /** Login pasien. Akun petugas dan manajer hanya lewat /masuk/internal. */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'username.required' => 'Nomor ponsel wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);
        // "Masuk sebagai" di layar login: menentukan tujuan akun pasien, bukan role terpisah.
        $as = $request->validate(['as' => ['nullable', 'in:patient,companion']])['as'] ?? 'patient';
        $credentials['username'] = $this->accountName($credentials['username']);

        // Akun yang dinonaktifkan tetap menyimpan riwayatnya, tetapi tidak bisa login lagi.
        if (! Auth::attempt([...$credentials, 'is_active' => true])) {
            throw ValidationException::withMessages(['username' => 'Nomor ponsel atau kata sandi salah.']);
        }
        if ($request->user()->role !== UserRole::Patient) {
            Auth::logout();
            throw ValidationException::withMessages(['username' => 'Akun petugas dan manajemen masuk melalui halaman masuk internal.']);
        }

        return $this->signedIn($request, $as === 'companion');
    }

    /** Figma 47:2 "Login · Petugas dan Manajemen": akun internal memilih role-nya lebih dulu. */
    public function createInternal(): Response
    {
        return Inertia::render('InternalLogin', [
            'demoAccounts' => config('hytrack.demo_controls')
                ? 'Akun demo — petugas: dina · dokter: rina · laboratorium: rani · farmasi: dinda · manajemen: manajer · kata sandi: '.config('hytrack.demo_password')
                : null,
        ]);
    }

    public function storeInternal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'as' => ['required', 'in:staff,manager'],
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'as.required' => 'Pilih peran Anda.',
            'username.required' => 'ID pengguna wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        if (! Auth::attempt(['username' => $data['username'], 'password' => $data['password'], 'is_active' => true])) {
            throw ValidationException::withMessages(['username' => 'ID pengguna atau kata sandi salah.']);
        }
        // Role yang dipilih harus role akun itu sendiri; akun pasien tidak pernah masuk lewat sini.
        if ($request->user()->role->value !== $data['as']) {
            $role = $request->user()->role;
            Auth::logout();
            throw ValidationException::withMessages(['as' => match ($role) {
                UserRole::Patient => 'Akun pasien masuk melalui halaman masuk pasien.',
                UserRole::Staff => 'Akun ini terdaftar sebagai Petugas. Pilih peran Petugas.',
                UserRole::Manager => 'Akun ini terdaftar sebagai Manajemen. Pilih peran Manajemen.',
            }]);
        }

        return $this->signedIn($request);
    }

    public function createAccount(): Response
    {
        return Inertia::render('Register');
    }

    /** Langkah 1/3: periksa formulir, lalu kirim kode. Akun baru dibuat setelah langkah 2. */
    public function storeAccount(Request $request, SignupVerification $signup): RedirectResponse
    {
        $request->session()->put('signup', $signup->start($signup->validated($request)));

        return redirect('/daftar/verifikasi');
    }

    /** Step 2/3, Figma "Kode OTP" (32:286). */
    public function verification(Request $request, SignupVerification $signup): Response|RedirectResponse
    {
        $token = $request->session()->get('signup');
        if (! $signup->exists($token)) {
            return redirect('/daftar');
        }

        return Inertia::render('RegisterOtp', $signup->screen($token));
    }

    public function verify(Request $request, SignupVerification $signup): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'digits:6']], [
            'code.required' => 'Masukkan 6 digit kode OTP.',
            'code.digits' => 'Masukkan 6 digit kode OTP.',
        ])['code'];
        $user = $signup->createAccount($signup->verify((string) $request->session()->get('signup'), $code));
        $request->session()->forget('signup');

        Auth::login($user);
        // Halaman yang tadinya dituju (mis. kembali ke tautan undangan), dibuka setelah layar sukses.
        $request->session()->put('signup_next', $this->signedIn($request)->getTargetUrl());

        return redirect('/daftar/selesai');
    }

    public function resend(Request $request, SignupVerification $signup): RedirectResponse
    {
        $signup->resend((string) $request->session()->get('signup'));

        return back()->with('status', 'Kode baru telah dikirim.');
    }

    /** Step 3/3, Figma "Verifikasi berhasil" (32:330). */
    public function verified(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('RegisterVerified', [
            'phone' => SignupVerification::mask($user->patient?->phone_number ?? $user->username),
            'next' => $request->session()->get('signup_next', '/'),
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $internal = $request->user()?->role !== UserRole::Patient;
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($internal ? '/masuk/internal' : '/masuk');
    }

    /** Pasien login dengan nomor ponsel; petugas dan manajer tetap memakai username. */
    private function accountName(string $login): string
    {
        if (preg_match('/[a-z]/i', $login)) {
            return $login;
        }

        return User::whereHas('patient', fn ($patient) => $patient->wherePhone(Patient::normalizePhone($login)))
            ->value('username') ?? $login;
    }

    private function signedIn(Request $request, bool $asCompanion = false): RedirectResponse
    {
        $request->session()->regenerate();
        $user = $request->user();
        $role = $user->role;
        // Diingat selama sesi, jadi membuka ulang aplikasi ("/") kembali ke tampilan pendamping.
        $request->session()->put('companion', $asCompanion && $role === UserRole::Patient);

        // URL tujuan disimpan saat belum login dan bisa jadi milik role lain.
        $intended = $request->session()->pull('url.intended');
        if ($intended && $role->owns(parse_url($intended, PHP_URL_PATH) ?? '/')) {
            return redirect($intended);
        }

        // Pendamping adalah akun pasien yang mengikuti kunjungan orang lain: buka kunjungan itu,
        // atau daftarnya bila ada beberapa (atau belum ada). Petugas dan manajer mengabaikan pilihan ini.
        if ($request->session()->get('companion')) {
            return redirect(app(CompanionInvitations::class)->home($user) ?? '/pendampingan');
        }

        return redirect($role->home());
    }
}
