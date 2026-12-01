<?php

use Faridibin\Paystack\Enums\WebhookEvent;
use Faridibin\PaystackLaravel\Events\BankTransferRejectedEvent;
use Faridibin\PaystackLaravel\Events\ChargeSuccessEvent;
use Faridibin\PaystackLaravel\Events\TransferSucceededEvent;
use Faridibin\PaystackLaravel\Events\WebhookHandled;
use Faridibin\PaystackLaravel\Events\WebhookReceived;
use Faridibin\PaystackLaravel\Http\Middleware\ValidateWebhookSignature;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\AppWebhookController;
use Tests\TestCase;

/**
 * Build a JSON webhook body for the given event.
 *
 * @param string $event The Paystack event name, e.g. charge.success
 * @param array $data The event data
 * @return string
 */
function webhookPayload(string $event, array $data = []): string
{
    return json_encode(['event' => $event, 'data' => $data]);
}

/**
 * Sign a webhook body with the test secret key, as Paystack would.
 *
 * @param string $payload The raw JSON body
 * @return string
 */
function webhookSignature(string $payload): string
{
    return hash_hmac('sha512', $payload, TestCase::SECRET_KEY);
}

/**
 * POST a correctly signed webhook to the default route from a Paystack IP.
 *
 * @param \Tests\TestCase $test The running test case
 * @param string $event The Paystack event name, e.g. charge.success
 * @param array $data The event data
 * @return \Illuminate\Testing\TestResponse
 */
function sendWebhook($test, string $event, array $data = [])
{
    $payload = webhookPayload($event, $data);

    return $test->call(
        'POST',
        route('paystack.webhook.handle'),
        [],
        [],
        [],
        [
            'REMOTE_ADDR' => '52.31.139.75',
            'HTTP_X_PAYSTACK_SIGNATURE' => webhookSignature($payload),
            'CONTENT_TYPE' => 'application/json',
        ],
        $payload
    );
}

it('rejects a request with no signature header', function () {
    $this->postJson(route('paystack.webhook.handle'), ['event' => 'charge.success', 'data' => []])
        ->assertStatus(403);
});

it('rejects a request with an invalid signature', function () {
    $this->call(
        'POST',
        route('paystack.webhook.handle'),
        [],
        [],
        [],
        ['REMOTE_ADDR' => '52.31.139.75', 'HTTP_X_PAYSTACK_SIGNATURE' => 'bad-sig', 'CONTENT_TYPE' => 'application/json'],
        webhookPayload('charge.success')
    )->assertStatus(403);
});

it('dispatches WebhookReceived for any valid webhook', function () {
    Event::fake();

    sendWebhook($this, 'charge.success', ['id' => 1]);

    Event::assertDispatched(WebhookReceived::class, fn($e) => $e->event === WebhookEvent::CHARGE_SUCCESS);
});

it('dispatches ChargeSuccessEvent for charge.success', function () {
    Event::fake();

    sendWebhook($this, 'charge.success', ['id' => 1, 'reference' => 'ref_xxx']);

    Event::assertDispatched(ChargeSuccessEvent::class, fn($e) => $e->data['reference'] === 'ref_xxx');
    Event::assertDispatched(WebhookHandled::class);
});

it('dispatches TransferSucceededEvent for transfer.success', function () {
    Event::fake();

    sendWebhook($this, 'transfer.success', ['transfer_code' => 'TRF_xxx']);

    Event::assertDispatched(TransferSucceededEvent::class, fn($e) => $e->data['transfer_code'] === 'TRF_xxx');
});

it('dispatches BankTransferRejectedEvent for bank.transfer.rejected', function () {
    Event::fake();

    sendWebhook($this, 'bank.transfer.rejected', ['reference' => 'ref_rejected'])->assertOk();

    Event::assertDispatched(WebhookReceived::class, fn($e) => $e->event === WebhookEvent::BANK_TRANSFER_REJECTED);
    Event::assertDispatched(BankTransferRejectedEvent::class, fn($e) => $e->data['reference'] === 'ref_rejected' && $e->account === null);
    Event::assertDispatched(WebhookHandled::class);
});

it('accepts a webhook for an event the package does not know, with a null event and its name', function () {
    Event::fake();

    sendWebhook($this, 'direct_debit.authorization.active', ['reference' => 'ref_mandate'])->assertOk();

    Event::assertDispatched(WebhookReceived::class, fn($e) => $e->event === null
        && $e->eventName === 'direct_debit.authorization.active'
        && $e->data['reference'] === 'ref_mandate');
    Event::assertNotDispatched(WebhookHandled::class);
});

it('gives known events their name too', function () {
    Event::fake();

    sendWebhook($this, 'charge.success', ['reference' => 'ref_xxx']);

    Event::assertDispatched(WebhookReceived::class, fn($e) => $e->eventName === 'charge.success');
    Event::assertDispatched(WebhookHandled::class, fn($e) => $e->eventName === 'charge.success');
});

it('lets an app\'s own controller handle an event the package does not know', function () {
    Event::fake();
    Route::post('hooks/paystack-unknown', [AppWebhookController::class, 'handle'])
        ->middleware(ValidateWebhookSignature::class);

    $payload = webhookPayload('direct_debit.authorization.created', ['reference' => 'ref_mandate']);
    $this->call('POST', '/hooks/paystack-unknown', [], [], [], [
        'REMOTE_ADDR' => '52.31.139.75',
        'HTTP_X_PAYSTACK_SIGNATURE' => webhookSignature($payload),
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertOk();

    expect(AppWebhookController::$handledUnknown)->toBe('ref_mandate');
    Event::assertDispatched(WebhookHandled::class, fn($e) => $e->event === null && $e->eventName === 'direct_debit.authorization.created');
});

it('still rejects a webhook with no event name', function () {
    $payload = json_encode(['data' => []]);

    $this->call('POST', route('paystack.webhook.handle'), [], [], [], [
        'REMOTE_ADDR' => '52.31.139.75',
        'HTTP_X_PAYSTACK_SIGNATURE' => webhookSignature($payload),
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertStatus(422);
});

it('returns 200 for a known event', function () {
    Event::fake();

    $response = sendWebhook($this, 'charge.success');

    expect($response->getStatusCode())->toBe(200);
});

it('rejects a webhook with 403 (not a 500) when no secret key is configured', function () {
    config(['paystack.secret_key' => null]);

    sendWebhook($this, 'charge.success')->assertStatus(403);
});
