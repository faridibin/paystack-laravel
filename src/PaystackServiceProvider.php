<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel;

use Faridibin\Paystack\Paystack as PaystackSDK;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;

/**
 * Laravel service provider for the Paystack package.
 *
 * Registers the factory, the default `paystack` singleton (the app's own key),
 * publishes configuration files, loads routes, and registers views.
 */
class PaystackServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * PaystackFactory is bound, not a singleton: it is stateless and cheap, and each
     * resolution is tied to the container that resolved it (Octane gives each request
     * its own). The `paystack` singleton uses the app's own key; per-workspace keys go
     * through PaystackFactory::make() or Paystack::using(), which never touch it.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/paystack.php',
            'paystack'
        );

        $this->app->bind(PaystackFactory::class, fn (Container $app) => new PaystackFactory($app));

        $this->app->singleton('paystack', fn (Container $app) => $app->make(PaystackFactory::class)->default());

        $this->app->alias('paystack', PaystackSDK::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/paystack.php' => config_path('paystack.php'),
        ], 'paystack-config');

        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');

        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'paystack');

        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/paystack'),
        ]);
    }
}
