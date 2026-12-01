<?php

/**
 * Point 2: a client for any secret key, without touching the default singleton.
 */

use Faridibin\Paystack\Paystack as PaystackSDK;
use Faridibin\Paystack\Services\Miscellaneous;
use Faridibin\Paystack\Services\Payments\Transactions\Transactions;
use Faridibin\Paystack\Services\Verification;
use Faridibin\PaystackLaravel\Facades\Paystack;
use Faridibin\PaystackLaravel\Http\PaystackHttpClient;
use Faridibin\PaystackLaravel\PaystackFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\VerifyWorkspacePayment;
use Tests\Fixtures\WorkspaceKeys;
use Tests\TestCase;

const OWN_KEY = TestCase::SECRET_KEY;
const WORKSPACE_A_KEY = WorkspaceKeys::WORKSPACE_A;
const WORKSPACE_B_KEY = WorkspaceKeys::WORKSPACE_B;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['api.paystack.co/*' => Http::response(paystackBody(['status' => 'success']))]);
});

it('builds a fully registered client for any key from the container', function () {
    $paystack = app(PaystackFactory::class)->make(WORKSPACE_A_KEY);

    expect($paystack)->toBeInstanceOf(PaystackSDK::class)
        ->and($paystack->getClient())->toBeInstanceOf(PaystackHttpClient::class)
        ->and($paystack->getClient()->getSecretKey())->toBe(WORKSPACE_A_KEY)
        ->and($paystack->transactions())->toBeInstanceOf(Transactions::class)
        ->and($paystack->miscellaneous())->toBeInstanceOf(Miscellaneous::class)
        ->and($paystack->verification())->toBeInstanceOf(Verification::class);
});

it('gives a client for any key from the facade', function () {
    $paystack = Paystack::using(WORKSPACE_A_KEY);

    expect($paystack->getClient()->getSecretKey())->toBe(WORKSPACE_A_KEY)
        ->and($paystack->transactions())->toBeInstanceOf(Transactions::class);
});

it('returns a new instance on every call and never the default singleton', function () {
    $default = Paystack::getFacadeRoot();
    $first = Paystack::using(WORKSPACE_A_KEY);
    $second = Paystack::using(WORKSPACE_A_KEY);

    expect($first)->not->toBe($second)
        ->and($first->getClient())->not->toBe($second->getClient())
        ->and($first)->not->toBe($default)
        ->and($first->transactions())->not->toBe($default->transactions());
});

it('leaves the default singleton on the app\'s own key', function () {
    Paystack::using(WORKSPACE_A_KEY)->transactions()->verify('ref_a');
    app(PaystackFactory::class)->make(WORKSPACE_B_KEY)->transactions()->verify('ref_b');

    expect(Paystack::getFacadeRoot())->toBe(app('paystack'))
        ->and(Paystack::getClient()->getSecretKey())->toBe(OWN_KEY);

    Paystack::transactions()->verify('ref_own');

    $sent = Http::recorded()->map(fn ($pair) => [basename($pair[0]->url()), authHeader($pair[0])])->all();

    expect($sent)->toBe([
        ['ref_a', 'Bearer ' . WORKSPACE_A_KEY],
        ['ref_b', 'Bearer ' . WORKSPACE_B_KEY],
        ['ref_own', 'Bearer ' . OWN_KEY],
    ]);
});

it('keeps each key on its own requests when clients are interleaved, as in a long-running worker', function () {
    $a = Paystack::using(WORKSPACE_A_KEY);
    $b = Paystack::using(WORKSPACE_B_KEY);

    foreach (range(1, 3) as $i) {
        $a->transactions()->verify("a{$i}");
        Paystack::transactions()->verify("own{$i}");
        $b->transactions()->verify("b{$i}");
    }

    $expected = ['a' => WORKSPACE_A_KEY, 'own' => OWN_KEY, 'b' => WORKSPACE_B_KEY];

    Http::assertSentCount(9);
    Http::recorded()->each(function ($pair) use ($expected) {
        $owner = preg_replace('/\d+$/', '', basename($pair[0]->url()));

        expect(authHeader($pair[0]))->toBe('Bearer ' . $expected[$owner]);
    });
});

it('is safe in queued jobs: each job uses its workspace key and no key is queued', function () {
    VerifyWorkspacePayment::dispatch(1, 'ref_job_a');
    VerifyWorkspacePayment::dispatch(2, 'ref_job_b');
    VerifyWorkspacePayment::dispatch(1, 'ref_job_a2');

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/ref_job_a') && authHeader($r) === 'Bearer ' . WORKSPACE_A_KEY);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/ref_job_b') && authHeader($r) === 'Bearer ' . WORKSPACE_B_KEY);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/ref_job_a2') && authHeader($r) === 'Bearer ' . WORKSPACE_A_KEY);

    expect(serialize(new VerifyWorkspacePayment(1, 'ref')))->not->toContain(WORKSPACE_A_KEY)
        ->and(Paystack::getClient()->getSecretKey())->toBe(OWN_KEY);
});

it('refuses to serialize a client, so a key can never end up in a queue payload', function () {
    expect(fn () => serialize(Paystack::using(WORKSPACE_A_KEY)))
        ->toThrow(LogicException::class, 'cannot be serialized');
});

it('keeps the key out of debug output', function () {
    expect(print_r(Paystack::using(WORKSPACE_A_KEY), true))->not->toContain(WORKSPACE_A_KEY);
});

it('reads config on every call, so runtime changes apply to new clients', function () {
    config(['paystack.timeout' => 7]);

    expect(Paystack::using(WORKSPACE_A_KEY)->getClient()->getOptions()->timeout)->toBe(7.0);
});

it('injects the default client when type-hinting the SDK class', function () {
    expect(app(PaystackSDK::class))->toBe(app('paystack'))
        ->and(app(PaystackSDK::class)->getClient()->getSecretKey())->toBe(OWN_KEY);
});
