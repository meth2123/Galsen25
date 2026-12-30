<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Parties classées et tournois : l'adresse e-mail doit être vérifiée. */
class EnsureVerifiedEmail
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();

        if ($u && ! $u->is_guest && $u->email_verified_at === null) {
            return response()->json([
                'error' => 'Vérifiez d’abord votre adresse e-mail : un lien vous a été envoyé (voir le bandeau en haut du site).',
                'email_unverified' => true,
            ], 403);
        }

        return $next($request);
    }
}
