<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();

        if (! $u || (! $u->is_admin && ! $u->is_moderator)) {
            return response()->json(['error' => 'Accès réservé à l’équipe de modération.'], 403);
        }

        return $next($request);
    }
}
