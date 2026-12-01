<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Ai\Adapters\OpenAiAdapter;
use App\Services\Ai\Contracts\AiProviderInterface;
use App\Services\Notifications\Contracts\EmailNotificationServiceInterface;
use App\Services\Notifications\Contracts\SmsNotificationServiceInterface;
use App\Services\Notifications\EmailNotificationService;
use App\Services\Notifications\SmsNotificationService;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AiProviderInterface::class, OpenAiAdapter::class);
        $this->app->bind(EmailNotificationServiceInterface::class, EmailNotificationService::class);
        $this->app->bind(SmsNotificationServiceInterface::class, SmsNotificationService::class);

        // Deshabilitar estrictamente Laravel Telescope fuera de entorno local
        if (! $this->app->environment('local') && class_exists('Laravel\\Telescope\\Telescope')) {
            \call_user_func(['Laravel\\Telescope\\Telescope', 'stopRecording']);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('production') || str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
