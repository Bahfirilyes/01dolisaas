<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // gamme par défaut (la première) ; l'API d'administration active celle de l'adresse appelée
        if ($first = \App\Support\Gamme::keys()[0] ?? null) {
            \App\Support\Gamme::use($first);
        }
    }
}
