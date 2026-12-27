<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Les invités jouent contre l'IA uniquement : tout le reste demande un vrai compte. */
class EnsureRegistered
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->is_guest) {
            return response()->json([
                'error' => "Cette fonction demande un compte gratuit. Les invités peuvent seulement jouer contre l'IA.",
            ], 403);
        }

        return $next($request);
    }
}
