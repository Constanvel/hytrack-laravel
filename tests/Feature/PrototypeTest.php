<?php

namespace Tests\Feature;

use Tests\TestCase;

class PrototypeTest extends TestCase
{
    /** Backend tetap ada: tamu diarahkan ke login asli; prototipe tetap di /prototipe. */
    public function test_home_signs_in_and_the_prototype_stays_available(): void
    {
        $this->get('/')->assertRedirect('/masuk');
        $this->get('/prototipe/masuk')->assertOk();
    }

    public function test_prototype_is_served_without_session_or_database(): void
    {
        config(['database.default' => 'unreachable']); // query apa pun akan melempar error

        $this->get('/prototipe/kunjungan')
            ->assertOk()
            ->assertSee('Mode prototype')
            ->assertCookieMissing(config('session.cookie'));
    }
}
