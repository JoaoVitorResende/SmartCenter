<?php

namespace App\Providers;

use App\Modules\ArtificialIntelligence\Contracts\MessageClassifierInterface;
use App\Modules\ArtificialIntelligence\Services\OllamaClassifier;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(MessageClassifierInterface::class, OllamaClassifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
