<?php

/**
 * The webhook settings an app can change: the IP list, the route parameter that
 * names the account, the response to a rejected webhook, and checking a webhook
 * on a route of its own with Paystack::verifyWebhook().
 */

use Faridibin\Paystack\Webhook;
use Faridibin\PaystackLaravel\Events\WebhookReceived;
use Faridibin\PaystackLaravel\Facades\Paystack;
use Faridibin\PaystackLaravel\Http\Middleware\ValidateWebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\AppWebhookController;
use Tests\TestCase;

/**
 * The secret key of the tenant in these tests.
 */
const TENANT_KEY = 'sk_test_tenant_7';

/**
 * POST a webhook signed with the given key.
 *
 * @param \Tests\TestCase $test The running test case
 * @param string $url The webhook URL
 * @param string $signingKey The secret key used to sign the body
 * @param string $ip The client IP address the request comes from
 * @return \Illuminate\Testing\TestResponse
 */
function postWebhookTo($test, string $url, string $signingKey, string $ip = '52.31.139.75')
{
    $payload = json_encode(['event' => 'charge.success', 'data' => ['reference' => 'ref_1']]);

    return $test->call('POST', $url, [], [], [], [
        'REMOTE_ADDR' => $ip,
        'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, $signingKey),
        'CONTENT_TYPE' => 'application/json',
    ], $payload);
}

/**
 * Build a webhook request without sending it, for Paystack::verifyWebhook().
 *
 * @param string $signingKey The secret key used to sign the body
 * @param string $ip The client IP address the request comes from
 * @param string $method The HTTP method
 * @return Request
 */
function webhookRequest(string $signingKey, string $ip = '52.31.139.75', string $method = 'POST'): Request
{
    $payload = json_encode(['event' => 'charge.success', 'data' => []]);

    return Request::create('/hooks', $method, [], [], [], [
        'REMOTE_ADDR' => $ip,
        'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, $signingKey),
        'CONTENT_TYPE' => 'application/json',
    ], $payload);
}

it('answers a rejected webhook with the configured status, silently below 400', function () {
    Event::fake();
    config()->set('paystack.webhooks.failure_status', 200);

    $response = postWebhookTo($this, route('paystack.webhook.handle'), 'sk_test_wrong');

    $response->assertStatus(200);
    expect($response->getContent())->toBe('');
    Event::assertNotDispatched(WebhookReceived::class);
});

it('throws the configured status from 400 up', function () {
    config()->set('paystack.webhooks.failure_status', '401');

    postWebhookTo($this, route('paystack.webhook.handle'), 'sk_test_wrong')->assertStatus(401);
});

it('falls back to 403 when the failure status is not an HTTP status', function (mixed $status) {
    config()->set('paystack.webhooks.failure_status', $status);

    postWebhookTo($this, route('paystack.webhook.handle'), 'sk_test_wrong')->assertForbidden();
})->with(['nonsense', 0, 700, null]);

it('accepts webhooks only from the configured IPs', function (string|array $ips) {
    config()->set('paystack.webhooks.ips', $ips);

    postWebhookTo($this, route('paystack.webhook.handle'), TestCase::SECRET_KEY, '10.0.0.2')->assertOk();
    postWebhookTo($this, route('paystack.webhook.handle'), TestCase::SECRET_KEY, '52.31.139.75')->assertForbidden();
})->with([
    'comma-separated string' => ['10.0.0.1, 10.0.0.2'],
    'array' => [['10.0.0.1', '10.0.0.2']],
]);

it('uses Paystack\'s IPs when the list is empty', function () {
    config()->set('paystack.webhooks.ips', '');

    foreach (Webhook::PAYSTACK_WHITELISTED_IPS as $ip) {
        postWebhookTo($this, route('paystack.webhook.handle'), TestCase::SECRET_KEY, $ip)->assertOk();
    }
});

it('reads the account from the configured route parameter on a shared route', function () {
    config()->set('paystack.webhooks.account_parameter', 'tenant');
    Paystack::resolveWebhookSecretUsing(fn (string $account) => $account === '7' ? TENANT_KEY : null);
    AppWebhookController::$seenAccount = 'unset';

    Route::post('webhooks/{provider}/{tenant}', [AppWebhookController::class, 'handle'])
        ->middleware(ValidateWebhookSignature::class);

    postWebhookTo($this, '/webhooks/paystack/7', TENANT_KEY)->assertOk();
    expect(AppWebhookController::$seenAccount)->toBe('7');

    postWebhookTo($this, '/webhooks/paystack/7', TestCase::SECRET_KEY)->assertForbidden();
    postWebhookTo($this, '/webhooks/paystack/8', TENANT_KEY)->assertForbidden();
});

it('still reads {account} on the package\'s own route when another parameter is configured', function () {
    config()->set('paystack.webhooks.account_parameter', 'tenant');
    Paystack::resolveWebhookSecretUsing(fn (string $account) => $account === '7' ? TENANT_KEY : null);

    postWebhookTo($this, route('paystack.webhook.account', ['account' => '7']), TENANT_KEY)->assertOk();
});

it('tells an app\'s own route whether a webhook is genuine, without throwing', function () {
    expect(Paystack::verifyWebhook(webhookRequest(TENANT_KEY), TENANT_KEY))->toBeTrue()
        ->and(Paystack::verifyWebhook(webhookRequest(TestCase::SECRET_KEY), TENANT_KEY))->toBeFalse()
        ->and(Paystack::verifyWebhook(webhookRequest(TENANT_KEY, '1.2.3.4'), TENANT_KEY))->toBeFalse()
        ->and(Paystack::verifyWebhook(webhookRequest(TENANT_KEY, method: 'GET'), TENANT_KEY))->toBeFalse()
        ->and(Paystack::verifyWebhook(webhookRequest(TENANT_KEY), ''))->toBeFalse();
});

it('checks against the app\'s own key when verifyWebhook() gets no key', function () {
    expect(Paystack::verifyWebhook(webhookRequest(TestCase::SECRET_KEY)))->toBeTrue()
        ->and(Paystack::verifyWebhook(webhookRequest(TENANT_KEY)))->toBeFalse();
});

it('lets a shared route answer a bad webhook with 2xx itself', function () {
    Route::post('webhooks/{provider}/{tenant}', fn (Request $request) => Paystack::verifyWebhook($request, TENANT_KEY)
        ? response('verified')
        : response()->noContent());

    postWebhookTo($this, '/webhooks/paystack/7', TENANT_KEY)->assertOk()->assertSee('verified');
    postWebhookTo($this, '/webhooks/paystack/7', 'sk_test_wrong')->assertNoContent();
});

it('writes bool query parameters as true and false through Laravel\'s HTTP client', function () {
    Http::fake(['*' => Http::response(['status' => true, 'message' => 'Banks retrieved', 'data' => []])]);

    Paystack::keyless()->miscellaneous()->listBanks('ghana', true);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'use_cursor=true'));
});
