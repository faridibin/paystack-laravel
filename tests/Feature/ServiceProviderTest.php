<?php

use Faridibin\Paystack\Paystack;
use Faridibin\PaystackLaravel\Facades\Paystack as PaystackFacade;
use Tests\TestCase;

it('registers the paystack singleton in the container', function () {
    $paystack = app('paystack');

    expect($paystack)->toBeInstanceOf(Paystack::class);
});

it('resolves the same instance each time', function () {
    $first = app('paystack');
    $second = app('paystack');

    expect($first)->toBe($second);
});

it('resolves via the facade', function () {
    expect(PaystackFacade::getFacadeRoot())->toBeInstanceOf(Paystack::class);
});

it('publishes the config file', function () {
    $this->artisan('vendor:publish', ['--tag' => 'paystack-config'])->assertExitCode(0);

    expect(config('paystack'))->toBeArray()
        ->toHaveKey('secret_key')
        ->toHaveKey('services')
        ->toHaveKey('routes');
});

it('has the secret key from environment', function () {
    expect(config('paystack.secret_key'))->toBe(TestCase::SECRET_KEY);
});

it('ships with every route off', function () {
    $config = require __DIR__ . '/../../config/paystack.php';

    expect($config['routes']['enabled'])->toBeFalse()
        ->and($config['routes']['transaction'])->toBeFalse();
});

it('loads the webhook routes but not the transaction route when routes are enabled', function () {
    $names = collect(app('router')->getRoutes()->getRoutes())->map(fn ($route) => $route->getName());

    expect($names)->toContain('paystack.webhook.handle', 'paystack.webhook.account')
        ->not->toContain('paystack.transaction.fetch');
});

it('loads the transaction route only when it is turned on too', function () {
    config()->set('paystack.routes.transaction', true);

    require __DIR__ . '/../../routes/web.php';

    $names = collect(app('router')->getRoutes()->getRoutes())->map(fn ($route) => $route->getName());

    expect($names)->toContain('paystack.transaction.fetch');
});

it('keeps the transaction route off for a published config from before it had its own switch', function () {
    config()->set('paystack.routes', ['enabled' => true, 'middleware' => []]);

    expect(config('paystack.routes.transaction', false))->toBeFalse();
});
