<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            abort(403, 'Akun Anda tidak aktif atau tidak memiliki akses.');
        }

        $userRole = $user->role?->name;

        if (! in_array($userRole, $roles, true)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Akses ditolak untuk peran Anda.'], 403);
            }

            if ($userRole === 'cashier') {
                return redirect()->route('booth.selector')
                    ->with('error', 'Halaman tersebut khusus untuk Pemilik Usaha (Owner).');
            }

            return redirect()->route('owner.dashboard')
                ->with('error', 'Akses ditolak.');
        }

        return $next($request);
    }
}
