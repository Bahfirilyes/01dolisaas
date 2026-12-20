<?php

namespace App\Http\Middleware;

use App\Support\Gamme;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API d'administration : /api/admin/<gamme>/... active la gamme demandée (404 si inconnue). */
class UseGamme
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->route('gamme');
        abort_unless(Gamme::exists($key), 404, 'Gamme inconnue.');
        Gamme::use($key);
        $request->route()->forgetParameter('gamme');

        return $next($request);
    }
}
