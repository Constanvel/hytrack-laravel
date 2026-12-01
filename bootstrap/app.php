<?php

use App\Exceptions\QueueRuleException;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Mode prototipe: layar dengan data contoh di browser. Tanpa middleware web, jadi tanpa sesi atau database.
        then: fn () => Route::view('/prototipe/{path?}', 'prototype')->where('path', '.*'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Di belakang edge Vercel: baca https dan IP klien dari header X-Forwarded-*,
        // kalau tidak, URL aset jadi http dan pembatas request (throttle) memakai IP proxy.
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [HandleInertiaRequests::class]);
        $middleware->alias(['role' => EnsureRole::class]);
        // Pengunjung yang belum login di halaman petugas dan manajemen diarahkan ke login internal.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('petugas', 'petugas/*', 'manajemen', 'manajemen/*') ? '/masuk/internal' : '/masuk');
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->role->home());
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Aturan antrean yang dilanggar adalah hal yang wajar: kembalikan pengguna dengan alasannya.
        $exceptions->dontReport(QueueRuleException::class);
        $exceptions->render(function (QueueRuleException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            Inertia::flash('error', $e->getMessage());

            return back();
        });
    })->create();
