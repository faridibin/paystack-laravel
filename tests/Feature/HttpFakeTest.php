<?php

/**
 * Point 5: requests go through Laravel's HTTP client, so an app can fake
 * Paystack with Http::fake() and assert on what was sent.
 */

use Faridibin\Paystack\Enums\Status;
use Faridibin\PaystackLaravel\Facades\Paystack;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

it('can be faked with Http::fake() and asserted with Http::assertSent()', function () {
    Http::fake([
        'api.paystack.co/transaction/initialize' => Http::response(paystackBody([
            'authorization_url' => 'https://checkout.paystack.com/abc',
            'access_code' => 'abc',
            'reference' => 'ref_123',
        ], 'Authorization URL created')),
    ]);

    $response = Paystack::transactions()->initialize(50000, 'customer@example.com', ['reference' => 'ref_123']);

    expect($response->getData()->authorization_url)->toBe('https://checkout.paystack.com/abc');

    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && $r->url() === 'https://api.paystack.co/transaction/initialize'
        && $r['email'] === 'customer@example.com'
        && $r['amount'] === 50000
        && $r['reference'] === 'ref_123'
        && $r->hasHeader('Accept', 'application/json')
        && authHeader($r) === 'Bearer ' . TestCase::SECRET_KEY);
    Http::assertSentCount(1);
});

it('works with fakes registered after the client was created', function () {
    $workspace = Paystack::using('sk_test_late');
    $default = Paystack::getFacadeRoot();

    Http::fake(['api.paystack.co/balance' => Http::response(paystackBody([['currency' => 'GHS', 'balance' => 1000]]))]);

    $workspace->balance()->fetch();
    $default->balance()->fetch();

    Http::assertSentCount(2);
});

it('blocks real calls under Http::preventStrayRequests()', function () {
    Http::preventStrayRequests();
    Http::fake(['api.paystack.co/bank*' => Http::response(paystackBody([]))]);

    Paystack::miscellaneous()->listBanks('ghana');

    expect(fn () => Paystack::balance()->fetch())->toThrow(RuntimeException::class);
});

it('supports response sequences', function () {
    Http::fake([
        'api.paystack.co/transaction/verify/*' => Http::sequence()
            ->push(paystackBody(['status' => 'ongoing']))
            ->push(paystackBody(['status' => 'success'])),
    ]);

    expect(Paystack::transactions()->verify('ref')->getData()->status)->toBe(Status::ONGOING)
        ->and(Paystack::transactions()->verify('ref')->getData()->status)->toBe(Status::SUCCESS);
});

it('lets an app assert nothing was sent', function () {
    Http::fake();

    Http::assertNothingSent();
});
