<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry;

use AhmedGamal\Fawry\Notifications\NotificationVerifier;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

final class FawryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/fawry.php', 'fawry');

        $this->app->singleton(FawryConfig::class, fn ($app) => new FawryConfig($app['config']->get('fawry')));
        $this->app->singleton(FawryClient::class, fn ($app) => new FawryClient(
            $app->make(HttpFactory::class),
            $app->make(FawryConfig::class),
        ));
        $this->app->singleton(NotificationVerifier::class, fn ($app) => new NotificationVerifier(
            $app->make(FawryConfig::class),
        ));
        $this->app->singleton(Fawry::class, fn ($app) => new Fawry(
            $app->make(FawryClient::class),
            $app->make(NotificationVerifier::class),
            $app->make('events'),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/fawry.php' => config_path('fawry.php')], 'fawry-config');
        }
    }
}
