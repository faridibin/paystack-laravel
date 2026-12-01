<?php

/**
 * Point 3: Paystack's public endpoints need no key; keyed ones fail clearly without one.
 */

use Faridibin\Paystack\Exceptions\MissingSecretKeyException;
use Faridibin\PaystackLaravel\Facades\Paystack;
use Faridibin\PaystackLaravel\PaystackFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake([
        'api.paystack.co/bank*' => Http::response(paystackBody([
            ['id' => 1, 'name' => 'Access Bank', 'slug' => 'access-bank', 'code' => '044', 'longcode' => '044150149',
             'gateway' => 'emandate', 'pay_with_bank' => false, 'supports_transfer' => true, 'available_for_direct_debit' => true,
             'active' => true, 'country' => 'Nigeria', 'currency' => 'NGN', 'type' => 'nuban', 'is_deleted' => false],
        ], 'Banks retrieved')),
        'api.paystack.co/country' => Http::response(paystackBody([
            ['id' => 1, 'active_for_dashboard_onboarding' => true, 'name' => 'Nigeria', 'iso_code' => 'NG',
             'default_currency_code' => 'NGN', 'integration_defaults' => [], 'calling_code' => '+234',
             'pilot_mode' => false, 'relationships' => []],
        ], 'Countries retrieved')),
    ]);
});

it('lists banks with no secret key configured at all', function () {
    config(['paystack.secret_key' => null]);
    refreshDefaultPaystack();

    $response = Paystack::miscellaneous()->listBanks('nigeria');

    expect(Paystack::hasSecretKey())->toBeFalse()
        ->and($response->getStatus())->toBeTrue()
        ->and($response->getData()->get()[0]->name)->toBe('Access Bank');

    Http::assertSent(fn (Request $r) => $r->method() === 'GET'
        && str_starts_with($r->url(), 'https://api.paystack.co/bank?')
        && str_contains($r->url(), 'country=nigeria')
        && !$r->hasHeader('Authorization'));
});

it('gives a keyless client on demand, even when the app has a key', function () {
    $response = Paystack::keyless()->miscellaneous()->listCountries();

    expect($response->getStatus())->toBeTrue()
        ->and($response->getData()->get()[0]->iso_code)->toBe('NG');

    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.paystack.co/country' && !$r->hasHeader('Authorization'));
});

it('builds a keyless client from the factory', function () {
    expect(app(PaystackFactory::class)->keyless()->hasSecretKey())->toBeFalse()
        ->and(app(PaystackFactory::class)->make()->hasSecretKey())->toBeFalse()
        ->and(Paystack::using('')->hasSecretKey())->toBeFalse();
});

it('fails clearly, without calling Paystack, when a keyed endpoint is called keyless', function () {
    expect(fn () => Paystack::keyless()->transactions()->initialize(5000, 'a@b.com'))
        ->toThrow(MissingSecretKeyException::class, 'A Paystack secret key is required to call POST /transaction/initialize');

    Http::assertNothingSent();
});

it('names the public endpoints in the error so the fix is obvious', function () {
    try {
        Paystack::keyless()->verification()->resolveAccount('0123456789', '058');
        $this->fail('Expected MissingSecretKeyException');
    } catch (MissingSecretKeyException $e) {
        expect($e->getMessage())->toContain('GET /bank/resolve')
            ->and($e->getMessage())->toContain('GET /bank, GET /country, GET /address_verification/states, GET /decision/bin/{bin}')
            ->and($e->getEndpoint())->toBe('/bank/resolve');
    }
});

it('throws for keyed endpoints even when the throw option is off', function () {
    config(['paystack.throw' => false]);

    expect(fn () => Paystack::keyless()->balance()->fetch())->toThrow(MissingSecretKeyException::class);
});
