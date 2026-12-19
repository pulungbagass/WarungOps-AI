<?php

namespace App\Providers;

use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\OperationalNote;
use App\Observers\EmbeddingObserver;
use Carbon\Carbon;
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
        Carbon::setLocale('id');

        Ingredient::observe(EmbeddingObserver::class);
        Menu::observe(EmbeddingObserver::class);
        OperationalNote::observe(EmbeddingObserver::class);
    }
}
