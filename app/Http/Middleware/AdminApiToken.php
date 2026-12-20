<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API d'administration : réservée à l'admin central 01Solutions (jeton partagé ADMIN_API_TOKEN). */
class AdminApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('services.admin_api.token');
        abort_if($token === '' || ! hash_equals($token, (string) $request->bearerToken()), 401, 'Jeton invalide.');

        return $next($request);
    }
}
