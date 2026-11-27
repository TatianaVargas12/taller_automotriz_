<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Ai\Adapters\OpenAiAdapter;
use App\Services\Ai\Contracts\AiProviderInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AiProviderInterface::class, OpenAiAdapter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Configuraciones globales de arranque
    }
}
