<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    private ?string $sentCode = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Halaman didaftarkan di resources/js/pages.ts, bukan satu file per komponen.
        config(['inertia.testing.ensure_pages_exist' => false]);
        $this->withoutVite();
        Event::listen(MessageLogged::class, function (MessageLogged $log) {
            if ($log->message === 'Kode OTP pendaftaran') {
                $this->sentCode = $log->context['code'];
            }
        });
    }

    /** Kode OTP yang dikirim langkah pendaftaran terakhir (di luar mode demo hanya masuk ke log). */
    protected function sentCode(): string
    {
        return $this->sentCode ?? $this->fail('No sign-up code was sent.');
    }

    /** Pendaftaran langkah 1 lalu langkah 2 dengan kode yang dikirim: seperti yang dilakukan orang. */
    protected function signUp(array $form): TestResponse
    {
        $this->post('/daftar', $form)->assertRedirect('/daftar/verifikasi');

        return $this->post('/daftar/verifikasi', ['code' => $this->sentCode()]);
    }
}
