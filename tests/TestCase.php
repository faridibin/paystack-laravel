<?php

namespace Tests;

use Faridibin\PaystackLaravel\PaystackServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * The app's own Paystack secret key in tests: the default client and webhook
     * signatures use it.
     */
    public const SECRET_KEY = 'sk_test_abc123';

    /**
     * Register the package's service provider with the test application.
     *
     * @param \Illuminate\Foundation\Application $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [PaystackServiceProvider::class];
    }

    /**
     * Register the Paystack facade alias with the test application.
     *
     * @param \Illuminate\Foundation\Application $app
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return [
            'Paystack' => \Faridibin\PaystackLaravel\Facades\Paystack::class,
        ];
    }

    /**
     * Set the test secret key that the default client and webhook signatures use,
     * and turn on the webhook routes, which are off by default.
     *
     * @param \Illuminate\Foundation\Application $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('paystack.secret_key', self::SECRET_KEY);
        $app['config']->set('paystack.routes.enabled', true);
    }
}
