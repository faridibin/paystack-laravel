<?php

/**
 * Point 4: miscellaneous (listBanks, listCountries) and verification
 * (resolveAccount) are on by default, and switching them on is documented.
 */

use Faridibin\Paystack\Exceptions\PaystackException;
use Faridibin\Paystack\Services\Miscellaneous;
use Faridibin\Paystack\Services\Verification;
use Faridibin\PaystackLaravel\Facades\Paystack;
use Faridibin\PaystackLaravel\PaystackServices;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('enables miscellaneous and verification in the shipped config', function () {
    expect(PaystackServices::getEnabledServices())->toHaveKeys(['miscellaneous', 'verification']);
});

it('exposes them on the default, per-key and keyless clients', function () {
    foreach ([Paystack::getFacadeRoot(), Paystack::using('sk_test_workspace'), Paystack::keyless()] as $paystack) {
        expect($paystack->miscellaneous())->toBeInstanceOf(Miscellaneous::class)
            ->and($paystack->verification())->toBeInstanceOf(Verification::class);
    }
});

it('resolves an account number with a workspace key', function () {
    Http::preventStrayRequests();
    Http::fake(['api.paystack.co/bank/resolve*' => Http::response(paystackBody(
        ['account_number' => '0123456789', 'account_name' => 'JOHN DOE', 'bank_id' => 9],
        'Account number resolved',
    ))]);

    $response = Paystack::using('sk_test_workspace')->verification()->resolveAccount('0123456789', '058');

    expect($response->getStatus())->toBeTrue()
        ->and($response->getData()->account_name)->toBe('JOHN DOE');

    Http::assertSent(fn (Request $r) => $r->method() === 'GET'
        && str_starts_with($r->url(), 'https://api.paystack.co/bank/resolve?')
        && str_contains($r->url(), 'account_number=0123456789')
        && str_contains($r->url(), 'bank_code=058')
        && authHeader($r) === 'Bearer sk_test_workspace');
});

it('explains a missing service, and the documented config lines switch it back on', function () {
    config(['paystack.services' => [PaystackServices::payments(['transactions' => true])]]);
    refreshDefaultPaystack();

    expect(fn () => Paystack::miscellaneous())->toThrow(PaystackException::class, 'Service [miscellaneous] not found.');

    config(['paystack.services' => [
        PaystackServices::payments(['transactions' => true]),
        PaystackServices::verification(),
        PaystackServices::miscellaneous(),
    ]]);
    refreshDefaultPaystack();

    expect(Paystack::miscellaneous())->toBeInstanceOf(Miscellaneous::class)
        ->and(Paystack::verification())->toBeInstanceOf(Verification::class);
});
