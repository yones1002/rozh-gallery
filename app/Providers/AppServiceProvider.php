<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Relations\Relation;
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
        // Aliases apply only when those models exist. User stays unmapped so
        // Sanctum keeps storing App\Models\User in tokenable_type.
        $map = [];

        if (class_exists('App\\Models\\Product')) {
            $map['product'] = 'App\\Models\\Product';
        }

        if (class_exists('App\\Models\\Post')) {
            $map['post'] = 'App\\Models\\Post';
        }

        if ($map !== []) {
            Relation::morphMap($map);
        }
    }
}
