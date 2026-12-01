<?php

/**
 * Webhooks from a workspace's own Paystack account: POST /paystack/webhook/{account},
 * signed with that account's key, which the app supplies through a resolver.
 */

use Faridibin\Paystack\Enums\WebhookEvent;
use Faridibin\PaystackLaravel\Contracts\WebhookSecretResolver;
use Faridibin\PaystackLaravel\Events\ChargeSuccessEvent;
use Faridibin\PaystackLaravel\Events\TransferSucceededEvent;
use Faridibin\PaystackLaravel\Events\WebhookHandled;
use Faridibin\PaystackLaravel\Events\WebhookReceived;
use Faridibin\PaystackLaravel\Facades\Paystack;
use Faridibin\PaystackLaravel\Http\Middleware\ValidateWebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\AppWebhookController;
use Tests\Fixtures\WorkspaceSecretResolver;
use Tests\TestCase;

const WS_KEYS = WorkspaceSecretResolver::KEYS;
const PAYSTACK_IP = '52.31.139.75';

/**
 * POST a webhook to a URL, signed with the given key, from the given IP.
 *
 * @param \Tests\TestCase $test The running test case
 * @param string $url The webhook URL
 * @param string $signingKey The secret key used to sign the body
 * @param string $event The Paystack event name
 * @param array $data The event data
 * @param string $ip The client IP address the request comes from
 * @return \Illuminate\Testing\TestResponse
 */
function postSignedWebhook($test, string $url, string $signingKey, string $event = 'charge.success', array $data = ['reference' => 'ref_1'], string $ip = PAYSTACK_IP)
{
    $payload = json_encode(['event' => $event, 'data' => $data]);

    return $test->call('POST', $url, [], [], [], [
        'REMOTE_ADDR' => $ip,
        'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, $signingKey),
        'CONTENT_TYPE' => 'application/json',
    ], $payload);
}

/**
 * The webhook URL for a workspace's own Paystack account.
 *
 * @param string $account The {account} URL segment
 * @return string
 */
function accountUrl(string $account): string
{
    return route('paystack.webhook.account', ['account' => $account]);
}

/**
 * Register the usual resolver and count how often it runs.
 *
 * @return ArrayObject
 */
function resolveFromWorkspaceKeys(): ArrayObject
{
    $calls = new ArrayObject();

    Paystack::resolveWebhookSecretUsing(function (string $account, Request $request) use ($calls) {
        $calls[] = [$account, $request->path()];

        return WS_KEYS[$account] ?? null;
    });

    return $calls;
}


it('accepts a webhook signed with the workspace\'s own key', function () {
    resolveFromWorkspaceKeys();

    postSignedWebhook($this, accountUrl('42'), WS_KEYS['42'])->assertOk();
});

it('tells listeners which workspace the webhook is for', function () {
    Event::fake();
    resolveFromWorkspaceKeys();

    postSignedWebhook($this, accountUrl('acme-ltd'), WS_KEYS['acme-ltd'], 'transfer.success', ['transfer_code' => 'TRF_1'])->assertOk();

    Event::assertDispatched(TransferSucceededEvent::class, fn ($e) => $e->account === 'acme-ltd' && $e->data['transfer_code'] === 'TRF_1');
    Event::assertDispatched(WebhookReceived::class, fn ($e) => $e->account === 'acme-ltd' && $e->event === WebhookEvent::TRANSFER_SUCCESS);
    Event::assertDispatched(WebhookHandled::class, fn ($e) => $e->account === 'acme-ltd');
});

it('passes the raw {account} segment and the request to the resolver', function () {
    $calls = resolveFromWorkspaceKeys();

    postSignedWebhook($this, accountUrl('42'), WS_KEYS['42']);

    expect($calls->getArrayCopy())->toBe([['42', 'paystack/webhook/42']]);
});

it('supports a resolver class bound in the container', function () {
    app()->bind(WebhookSecretResolver::class, WorkspaceSecretResolver::class);

    postSignedWebhook($this, accountUrl('42'), WS_KEYS['42'])->assertOk();
});

it('lets an app\'s own webhook controller read the account', function () {
    resolveFromWorkspaceKeys();
    Route::post('hooks/paystack/{account}', [AppWebhookController::class, 'handle'])
        ->middleware(ValidateWebhookSignature::class);

    postSignedWebhook($this, '/hooks/paystack/42', WS_KEYS['42'])->assertOk();

    expect(AppWebhookController::$seenAccount)->toBe('42');
});


it('rejects a workspace webhook signed with another key', function (string $wrongKey) {
    resolveFromWorkspaceKeys();

    postSignedWebhook($this, accountUrl('42'), $wrongKey)->assertForbidden();
})->with([
    'the app\'s own key' => [TestCase::SECRET_KEY],
    'another workspace\'s key' => [WS_KEYS['acme-ltd']],
]);

it('rejects an unknown workspace exactly like a bad signature, so accounts cannot be probed', function () {
    resolveFromWorkspaceKeys();

    $unknown = postSignedWebhook($this, accountUrl('9999'), 'sk_live_guess');
    $badSignature = postSignedWebhook($this, accountUrl('42'), 'sk_live_wrong');

    $unknown->assertForbidden();
    $badSignature->assertForbidden();
    expect($unknown->getContent())->toBe($badSignature->getContent());
});

it('rejects workspace webhooks when no resolver is registered', function () {
    postSignedWebhook($this, accountUrl('42'), WS_KEYS['42'])->assertForbidden();
});

it('rejects a workspace whose resolver returns a blank key', function () {
    Paystack::resolveWebhookSecretUsing(fn () => '   ');

    postSignedWebhook($this, accountUrl('42'), '   ')->assertForbidden();
});

it('does not run the key lookup for requests that are not from Paystack', function () {
    $calls = resolveFromWorkspaceKeys();

    postSignedWebhook($this, accountUrl('42'), WS_KEYS['42'], ip: '203.0.113.9')->assertForbidden();

    expect($calls)->toHaveCount(0);
});

it('only accepts id-like account segments', function (string $account) {
    $calls = resolveFromWorkspaceKeys();

    postSignedWebhook($this, '/paystack/webhook/' . $account, WS_KEYS['42'])->assertNotFound();

    expect($calls)->toHaveCount(0);
})->with(['a.b', '%2e%2e', 'x%00y', 'has space']);


it('never puts a workspace key in the dispatched events', function () {
    Event::fake();
    resolveFromWorkspaceKeys();

    postSignedWebhook($this, accountUrl('42'), WS_KEYS['42'])->assertOk();

    $event = Event::dispatched(ChargeSuccessEvent::class)->first()[0];

    expect(serialize($event))->not->toContain(WS_KEYS['42']);
});

it('keeps the default route on the app\'s own key with no account', function () {
    Event::fake();
    resolveFromWorkspaceKeys();

    postSignedWebhook($this, route('paystack.webhook.handle'), TestCase::SECRET_KEY)->assertOk();
    postSignedWebhook($this, route('paystack.webhook.handle'), WS_KEYS['42'])->assertForbidden();

    Event::assertDispatched(ChargeSuccessEvent::class, fn ($e) => $e->account === null);
});

it('keeps old-style event construction working', function () {
    expect((new ChargeSuccessEvent(['reference' => 'x']))->account)->toBeNull()
        ->and((new WebhookReceived(WebhookEvent::CHARGE_SUCCESS, []))->account)->toBeNull();
});
