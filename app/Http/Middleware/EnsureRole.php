<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();

        // Dicek di setiap request, jadi perubahan role atau penonaktifan berlaku tanpa login ulang.
        abort_unless($user?->role->value === $role && $user->is_active, 403);
        // Akun pasien tanpa profil pasien tidak punya apa pun yang boleh dilihat.
        abort_if($role === 'patient' && ! $user->patient, 403);
        // Aksi petugas dicatat atas nama profil petugas; akun tanpa profil itu tidak boleh beraksi.
        abort_if($role === 'staff' && ! $user->staff, 403);

        return $next($request);
    }
}
