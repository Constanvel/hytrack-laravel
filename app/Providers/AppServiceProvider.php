<?php

namespace App\Providers;

use App\Services\Otp\LoggedOtp;
use App\Services\Otp\OtpChannel;
use App\Services\Otp\WhatsAppOtp;
use App\Services\WhatsApp;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use Inertia\ExceptionResponse;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // POLYMORPHISM (banyak bentuk): siapa pun yang meminta OtpChannel mendapat WhatsAppOtp bila
        // WANGSAF_API_KEY diisi, dan LoggedOtp bila tidak. Diputuskan setiap kali dibuat, jadi config baru langsung berlaku.
        $this->app->bind(OtpChannel::class, fn ($app) => $app->make(WhatsApp::class)->enabled()
            ? $app->make(WhatsAppOtp::class)
            : new LoggedOtp);
    }

    public function boot(): void
    {
        // Vercel tidak punya hook deploy untuk migrasi: request pertama di setiap instance baru yang
        // menjalankannya. ponytail: dua instance yang menyala bersamaan bisa sama-sama migrasi; Postgres
        // membungkus tiap migrasi dalam transaksi, jadi request yang kalah gagal sekali dan request berikutnya melihatnya sudah selesai.
        if (config('hytrack.auto_migrate') && ! $this->app->runningInConsole()) {
            $this->app->booted(function () {
                $done = sys_get_temp_dir().'/hytrack-upgraded';
                if (! is_file($done)) {
                    Artisan::call('hytrack:upgrade');
                    touch($done);
                }
            });
        }

        // Error HTTP ditampilkan dengan layar error HyTrack, bukan halaman bawaan Laravel.
        Inertia::handleExceptionsUsing(function (ExceptionResponse $response) {
            $status = $response->statusCode();

            if ($response->request->expectsJson()) {
                return null;
            }

            if ($status === 419) {
                Inertia::flash('error', 'Sesi berakhir. Silakan coba lagi.');

                return back();
            }

            if (in_array($status, [403, 404, 503]) || ($status === 500 && ! config('app.debug'))) {
                return $response->render('ErrorPage', ['status' => $status]);
            }

            return null;
        });
    }
}
