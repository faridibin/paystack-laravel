# Paystack Laravel

[![Latest Version on Packagist](https://img.shields.io/packagist/v/faridibin/paystack-laravel.svg?style=flat-square)](https://packagist.org/packages/faridibin/paystack-laravel)
[![Total Downloads](https://img.shields.io/packagist/dt/faridibin/paystack-laravel.svg?style=flat-square)](https://packagist.org/packages/faridibin/paystack-laravel)
[![License](https://img.shields.io/packagist/l/faridibin/paystack-laravel.svg?style=flat-square)](https://packagist.org/packages/faridibin/paystack-laravel)

A Laravel wrapper for [faridibin/paystack-php](https://github.com/faridibin/paystack-php) with service provider, facade, per-key clients, webhook handling, and event dispatching.

## Requirements

- PHP 8.2+ (8.3+ for Laravel 13; PHP 8.6 needs Laravel 13, since Laravel 11 and 12 themselves don't run on it)
- Laravel 11, 12 or 13

## Installation

```bash
composer require faridibin/paystack-laravel:^0.3
```

The service provider is auto-discovered — no manual registration needed.

### Publish Configuration

```bash
php artisan vendor:publish --tag=paystack-config
```

This creates `config/paystack.php` in your application.

### Environment Variables

```env
PAYSTACK_SECRET_KEY=sk_test_your_secret_key_here
PAYSTACK_ROUTES_ENABLED=true # registers the webhook routes; off by default

# Optional
PAYSTACK_CURRENCY=GHS        # your app's default, read with config('paystack.currency'); requests without a currency use the Paystack account's own
PAYSTACK_TIMEOUT=30          # seconds to wait for a response (0 = forever)
PAYSTACK_CONNECT_TIMEOUT=10  # seconds to wait while connecting
PAYSTACK_RETRIES=0           # extra attempts; see "Timeouts and retries"
PAYSTACK_RETRY_DELAY=200     # first retry delay in ms, doubles each time
PAYSTACK_THROW=false         # throw typed exceptions instead of returning failed responses
PAYSTACK_TRANSACTION_ROUTE=false     # also register GET /paystack/transaction/{id}; see "Routes"
PAYSTACK_WEBHOOK_IPS=                # comma-separated IPs to accept webhooks from; empty uses Paystack's
PAYSTACK_WEBHOOK_FAILURE_STATUS=403  # response to a webhook that fails verification, e.g. 200 to answer silently
```

## Usage

### With your own key

The facade (and the `paystack` container binding) uses `PAYSTACK_SECRET_KEY`.

```php
use Faridibin\PaystackLaravel\Facades\Paystack;

// Initialize a transaction
$response = Paystack::transactions()->initialize(amount: 50000, email: 'customer@example.com');
$authUrl  = $response->getData()->authorization_url;

// Verify a transaction
Paystack::transactions()->verify('ref_abc123');

// Create a customer
Paystack::customers()->create([
    'email'      => 'john@example.com',
    'first_name' => 'John',
    'last_name'  => 'Doe',
]);

// Initiate a transfer (reference must be unique per request — required for idempotency)
Paystack::transfers()->initiateTransfer(
    amount:    5000,
    recipient: 'RCP_xxx',
    reference: 'salary_2026_04_15',
    optional:  ['reason' => 'Salary'],
);
```

Type-hinting the SDK class injects the same default client:

```php
use Faridibin\Paystack\Paystack;

public function __construct(private Paystack $paystack) {}
```

### With a workspace's own key

When each workspace (tenant, merchant…) enters its own Paystack secret key in your app, get a client for that key with `Paystack::using()`:

```php
use Faridibin\PaystackLaravel\Facades\Paystack;

$paystack = Paystack::using($workspace->paystack_secret_key);

$paystack->transactions()->initialize(amount: 50000, email: $customer->email);
$paystack->transactions()->verify($reference);
```

Or resolve the factory from the container:

```php
use Faridibin\PaystackLaravel\PaystackFactory;

$paystack = app(PaystackFactory::class)->make($workspace->paystack_secret_key);
```

Every call returns a **new, isolated client** with all your configured services registered. Nothing is cached or shared between keys, and the default client behind the facade is never changed. This is safe in web requests, queued jobs and long-running workers (Octane, Horizon).

In queued jobs, queue the workspace's id rather than the client or the key, and build the client in `handle()`. Clients refuse to be serialized, so a key can never end up in a queue payload:

```php
class VerifyPayment implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(public int $workspaceId, public string $reference) {}

    public function handle(): void
    {
        $workspace = Workspace::findOrFail($this->workspaceId);

        Paystack::using($workspace->paystack_secret_key)
            ->transactions()
            ->verify($this->reference);
    }
}
```

### Without a key: banks and countries

Some Paystack endpoints are public and need no secret key. Use a keyless client for them:

```php
$banks = Paystack::keyless()->miscellaneous()->listBanks('nigeria')->getData()->get();

foreach ($banks as $bank) {
    $bank->name; // "Access Bank"
    $bank->code; // "044"
}

$countries = Paystack::keyless()->miscellaneous()->listCountries();
```

The keyless endpoints are `GET /bank`, `GET /country`, `GET /address_verification/states` and `GET /decision/bin/{bin}` (`listBanks`, `listCountries`, `listStates`, `resolveCardBin`). If `PAYSTACK_SECRET_KEY` is empty, the facade itself runs keyless.

Calling any other endpoint without a key throws `MissingSecretKeyException` straight away, before anything is sent to Paystack:

```
A Paystack secret key is required to call POST /transaction/initialize. Create the client with a secret key;
only these endpoints work without one: GET /bank, GET /country, GET /address_verification/states, GET /decision/bin/{bin}.
```

### Verifying a bank account

`resolveAccount` needs a key — yours or the workspace's:

```php
$response = Paystack::using($workspace->paystack_secret_key)
    ->verification()
    ->resolveAccount(accountNumber: '0123456789', bankCode: '058');

if ($response->successful()) {
    $response->getData()->account_name; // "JOHN DOE"
}
```

### Handling errors

Failed calls return a failed `Response` by default. Each carries a typed exception with Paystack's message and the HTTP status:

```php
$response = Paystack::transactions()->verify($reference);

if ($response->failed()) {
    $e = $response->getException(); // e.g. NotFoundException
    $e->getMessage();               // Paystack's message
    $e->getStatusCode();            // 404
}
```

Call `->throw()` to throw it for a single call, or set `PAYSTACK_THROW=true` to throw on every failed call:

```php
use Faridibin\Paystack\Exceptions\{ApiException, AuthenticationException, ConnectionException};

try {
    $transaction = Paystack::using($workspace->paystack_secret_key)
        ->transactions()
        ->verify($reference)
        ->throw()
        ->getData();
} catch (AuthenticationException $e) {
    // The workspace's key is wrong or has been revoked.
} catch (ApiException $e) {
    report($e); // $e->getStatusCode(), $e->getMessage(), $e->getPaystackCode(), $e->getEndpoint()
} catch (ConnectionException $e) {
    // Timed out or could not reach Paystack.
}
```

| Exception                   | When                                                      |
| --------------------------- | --------------------------------------------------------- |
| `ValidationException`       | HTTP 400 or 422                                           |
| `AuthenticationException`   | HTTP 401 — the secret key was rejected                    |
| `NotFoundException`         | HTTP 404                                                  |
| `RateLimitException`        | HTTP 429                                                  |
| `ServerErrorException`      | HTTP 5xx                                                  |
| `ApiException`              | Any other HTTP error; the parent of all of the above      |
| `ConnectionException`       | No response: DNS failure, refused connection, timeout     |
| `MissingSecretKeyException` | A keyed endpoint was called without a key (always thrown) |

All of them extend `Faridibin\Paystack\Exceptions\PaystackException`. Secret keys and bearer tokens are redacted from every exception message and payload, the underlying HTTP exception (which holds the `Authorization` header) is never attached, and key arguments are marked `#[\SensitiveParameter]` so they stay out of stack traces. Reporting or logging these exceptions never writes a key.

### Timeouts and retries

Set in `config/paystack.php` or `.env` (see above). Defaults: 30s timeout, 10s connect timeout, no retries.

With `PAYSTACK_RETRIES` above zero, only failures that cannot have been processed twice are retried:

- **429 Too Many Requests** — retried for every request; Paystack rejected it unprocessed.
- **Connection errors and 5xx** — retried for **GET requests only**. A charge or transfer that timed out may already have gone through, so it is never resent.

Delays start at `PAYSTACK_RETRY_DELAY` milliseconds and double on each retry.

## Testing your app

Requests go through Laravel's HTTP client, so `Http::fake()` and friends work as usual — for the default client, `Paystack::using()` and `Paystack::keyless()` alike:

```php
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

Http::preventStrayRequests();

Http::fake([
    'api.paystack.co/transaction/initialize' => Http::response([
        'status'  => true,
        'message' => 'Authorization URL created',
        'data'    => ['authorization_url' => 'https://checkout.paystack.com/abc', 'access_code' => 'abc', 'reference' => 'ref_123'],
    ]),
    'api.paystack.co/bank*' => Http::response(['status' => true, 'message' => 'Banks retrieved', 'data' => []]),
]);

// ... run the code under test ...

Http::assertSent(fn (Request $request) =>
    $request->url() === 'https://api.paystack.co/transaction/initialize'
    && $request['email'] === 'customer@example.com'
    && $request->hasHeader('Authorization', 'Bearer ' . $workspace->paystack_secret_key)
);
```

Simulate failures the same way, e.g. `Http::response(['status' => false, 'message' => 'Invalid key'], 401)` produces an `AuthenticationException`, and `Http::sequence()` lets you test retries.

## Service Configuration

Every service is enabled by default, including `miscellaneous` (`listBanks`, `listCountries`, `listStates`) and `verification` (`resolveAccount`, `resolveCardBin`, `validateAccount`). The same services are available on the default, per-workspace and keyless clients.

To enable only some of them, edit `services` in `config/paystack.php`:

```php
use Faridibin\PaystackLaravel\PaystackServices;

'services' => [
    PaystackServices::payments([
        'transactions' => true,
        'customers'    => true,
        'refunds'      => true,
    ]),
    PaystackServices::recurring([
        'plans'         => true,
        'subscriptions' => true,
    ]),
    PaystackServices::transfers([
        'transfers'  => true,
        'recipients' => true,
    ]),
    PaystackServices::verification(),
    PaystackServices::miscellaneous(),
],
```

If you published the config from an older version and `Paystack::miscellaneous()` or `Paystack::verification()` throws `Service [...] not found`, add the last two lines above.

Calling a group method with no arguments enables all services in that group; passing `false` to a single service switches it off:

```php
PaystackServices::payments()      // enables all payment services
PaystackServices::balance(false)  // switches the balance service off
```

### Available Services

#### Commerce

| Facade call                | Service       |
| -------------------------- | ------------- |
| `Paystack::products()`     | Products      |
| `Paystack::paymentPages()` | Payment Pages |

#### Payments

| Facade call                    | Service            |
| ------------------------------ | ------------------ |
| `Paystack::transactions()`     | Transactions       |
| `Paystack::splits()`           | Transaction Splits |
| `Paystack::customers()`        | Customers          |
| `Paystack::charge()`           | Charge             |
| `Paystack::bulkCharges()`      | Bulk Charges       |
| `Paystack::refunds()`          | Refunds            |
| `Paystack::subaccounts()`      | Subaccounts        |
| `Paystack::disputes()`         | Disputes           |
| `Paystack::settlements()`      | Settlements        |
| `Paystack::paymentRequests()`  | Payment Requests   |
| `Paystack::dedicatedAccount()` | Dedicated Accounts |
| `Paystack::terminal()`         | Terminal           |
| `Paystack::applepay()`         | Apple Pay          |

#### Recurring

| Facade call                 | Service       |
| --------------------------- | ------------- |
| `Paystack::plans()`         | Plans         |
| `Paystack::subscriptions()` | Subscriptions |

#### Transfers

| Facade call              | Service             |
| ------------------------ | ------------------- |
| `Paystack::transfers()`  | Transfers           |
| `Paystack::recipients()` | Transfer Recipients |
| `Paystack::control()`    | Transfer Control    |

#### Other

| Facade call                   | Service          |
| ----------------------------- | ---------------- |
| `Paystack::integration()`     | Integration      |
| `Paystack::verification()`    | Verification     |
| `Paystack::miscellaneous()`   | Miscellaneous    |
| `Paystack::balance()`         | Balance          |
| `Paystack::directDebit()`     | Direct Debit     |
| `Paystack::virtualTerminal()` | Virtual Terminal |
| `Paystack::storefront()`      | Storefront       |
| `Paystack::order()`           | Order            |

## Webhook Handling

### Endpoint

Set `PAYSTACK_ROUTES_ENABLED=true` and the package registers a webhook route (routes are off by default):

```
POST /paystack/webhook
```

Incoming requests are validated against the `X-Paystack-Signature` header and the caller's IP address before any event is dispatched. The IP addresses are the ones in Paystack's docs; if Paystack announces new ones before this package is updated, list them in `PAYSTACK_WEBHOOK_IPS` (comma-separated).

### Webhooks from a workspace's own Paystack account

Paystack signs each account's webhooks with that account's own secret key. For workspaces that connected their own Paystack account, use the second route, which checks the signature with the workspace's key:

```
POST /paystack/webhook/{account}
```

`{account}` is your id for the workspace (an integer, UUID, ULID or slug: letters, digits, `-` and `_`). Give each workspace its own URL to paste into its Paystack dashboard (Settings → API Keys & Webhooks), e.g. `route('paystack.webhook.account', $workspace->id)`.

Then tell the package how to find the key, in a service provider's `boot()`:

```php
use Faridibin\PaystackLaravel\Facades\Paystack;

Paystack::resolveWebhookSecretUsing(
    fn (string $account) => Workspace::find($account)?->paystack_secret_key
);
```

Or bind a class implementing `Faridibin\PaystackLaravel\Contracts\WebhookSecretResolver` in the container.

The resolver runs before the signature is checked, so treat `$account` as untrusted input and keep the lookup cheap and side-effect free. It only runs for requests from Paystack's IP addresses. A webhook is rejected (with 403 unless you [change it](#rejected-webhooks)) when the IP is not Paystack's, there is no resolver, the account is unknown or has no key, or the signature does not match. An unknown account gets exactly the same response as a bad signature, so the URL cannot be used to find out which accounts exist.

Accepted webhooks dispatch the same events as the default route, with `$event->account` set to the `{account}` segment (it is `null` for webhooks to the default route). The key itself is never put in an event, since events may be queued:

```php
Event::listen(ChargeSuccessEvent::class, function (ChargeSuccessEvent $event) {
    $workspace = $event->account ? Workspace::find($event->account) : null; // null → your own account

    $reference = $event->data['reference'];
    // fulfil the workspace's order...
});
```

### Events

Every valid webhook dispatches `WebhookReceived`. If a specific handler exists on the controller, `WebhookHandled` is also dispatched after it runs.

```php
use Faridibin\PaystackLaravel\Events\WebhookReceived;
use Faridibin\PaystackLaravel\Events\WebhookHandled;

// Fired for every valid webhook
Event::listen(WebhookReceived::class, function (WebhookReceived $event) {
    // $event->event     → WebhookEvent enum case, or null for an event this package doesn't know
    // $event->eventName → the event name Paystack sent, e.g. "charge.success"
    // $event->data      → payload array
    // $event->account   → the {account} URL segment, or null for your own account
});

Event::listen(WebhookHandled::class, function (WebhookHandled $event) {
    // fired after a specific handler ran
});
```

### Events this package doesn't know

Paystack documents some events this package has no class for, such as Direct Debit's `direct_debit.authorization.created` and `direct_debit.authorization.active`, and it can add new ones at any time. The package still answers these with a 200, so Paystack doesn't retry them, and fires `WebhookReceived` with `event` set to `null` and `eventName` set to the name Paystack sent:

```php
Event::listen(WebhookReceived::class, function (WebhookReceived $event) {
    if ($event->eventName === 'direct_debit.authorization.active') {
        // the mandate can now be charged
    }
});
```

Or handle one in your own controller (see "Custom webhook handling") with a method named after the event, e.g. `onDirectDebitAuthorizationActive(array $payload): Response`.

### Specific webhook events

The package ships a dedicated event class for every Paystack webhook type:

| Event class                          | Paystack event                    |
| ------------------------------------ | --------------------------------- |
| `ChargeSuccessEvent`                 | `charge.success`                  |
| `ChargeDisputeCreatedEvent`          | `charge.dispute.create`           |
| `ChargeDisputeRemindEvent`           | `charge.dispute.remind`           |
| `ChargeDisputeResolvedEvent`         | `charge.dispute.resolve`          |
| `TransferSucceededEvent`             | `transfer.success`                |
| `TransferFailedEvent`                | `transfer.failed`                 |
| `TransferReversedEvent`              | `transfer.reversed`               |
| `SubscriptionCreatedEvent`           | `subscription.create`             |
| `SubscriptionDisabledEvent`          | `subscription.disable`            |
| `SubscriptionNotRenewedEvent`        | `subscription.not_renew`          |
| `SubscriptionExpiringCardsEvent`     | `subscription.expiring_cards`     |
| `InvoiceCreatedEvent`                | `invoice.create`                  |
| `InvoiceUpdateEvent`                 | `invoice.update`                  |
| `InvoicePaymentFailedEvent`          | `invoice.payment_failed`          |
| `PaymentrequestPendingEvent`         | `paymentrequest.pending`          |
| `PaymentrequestSucceededEvent`       | `paymentrequest.success`          |
| `RefundProcessedEvent`               | `refund.processed`                |
| `RefundPendingEvent`                 | `refund.pending`                  |
| `RefundFailedEvent`                  | `refund.failed`                   |
| `RefundProcessingEvent`              | `refund.processing`               |
| `CustomeridentificationSuccessEvent` | `customeridentification.success`  |
| `CustomeridentificationFailedEvent`  | `customeridentification.failed`   |
| `DedicatedaccountAssignSuccessEvent` | `dedicatedaccount.assign.success` |
| `DedicatedaccountAssignFailedEvent`  | `dedicatedaccount.assign.failed`  |
| `BankTransferRejectedEvent`          | `bank.transfer.rejected`          |

```php
use Faridibin\PaystackLaravel\Events\ChargeSuccessEvent;

Event::listen(ChargeSuccessEvent::class, function (ChargeSuccessEvent $event) {
    // $event->data — the webhook payload's data array
    $reference = $event->data['reference'];
    // fulfil the order...
});
```

### Custom webhook handling

Extend the webhook controller and add `on<EventName>` methods. The method name is derived by converting the Paystack event to camel case (e.g. `charge.success` → `onChargeSuccess`):

```php
namespace App\Http\Controllers;

use Faridibin\PaystackLaravel\Http\Controllers\WebhookController as BaseWebhookController;
use Symfony\Component\HttpFoundation\Response;

class PaystackWebhookController extends BaseWebhookController
{
    protected function onChargeSuccess(array $data): Response
    {
        // $data is the webhook payload's data array
        // update order status, send receipt, etc.
        return $this->successMethod();
    }

    protected function onTransferSuccess(array $data): Response
    {
        return $this->successMethod();
    }
}
```

Then register the route pointing to your controller in your application's `routes/web.php`:

```php
use Faridibin\PaystackLaravel\Http\Middleware\ValidateWebhookSignature;

Route::post('paystack/webhook', [PaystackWebhookController::class, 'handle'])
    ->middleware(ValidateWebhookSignature::class);

// Workspace accounts: the middleware passes the {account} segment to the resolver.
Route::post('paystack/webhook/{account}', [PaystackWebhookController::class, 'handle'])
    ->where('account', '[A-Za-z0-9_-]+')
    ->middleware(ValidateWebhookSignature::class);
```

Inside a handler, `$this->webhookAccount()` returns the `{account}` segment (or `null` on the default route).

If your route names the account differently, e.g. `/webhooks/paystack/{tenant}`, set `webhooks.account_parameter` in `config/paystack.php` to `'tenant'`. The middleware then passes `{tenant}` to the resolver and `webhookAccount()` returns it. `{account}` still works on the package's own route.

### Verifying a webhook yourself

On a route that takes webhooks from several providers, or wherever you want to decide the response yourself, use `Paystack::verifyWebhook()`. It returns a bool and never throws:

```php
use Faridibin\PaystackLaravel\Facades\Paystack;

Route::post('webhooks/{provider}/{tenant}', function (Request $request, string $provider, Tenant $tenant) {
    if (! Paystack::verifyWebhook($request, $tenant->paystack_secret_key)) {
        return response()->noContent();
    }

    // handle the event...
});
```

It checks the method, the caller's IP and the signature, as the middleware does. Without a key, it uses the resolver when the route names an account, and `PAYSTACK_SECRET_KEY` otherwise.

### Rejected webhooks

A webhook that fails verification gets a 403 by default. Set `PAYSTACK_WEBHOOK_FAILURE_STATUS` to change it: a status below 400 (e.g. `200`) returns an empty response, so the sender stops retrying; 400 and above is thrown as an `HttpException` for your exception handler to render. No events are dispatched either way.

## Routes

Routes are off by default. `PAYSTACK_ROUTES_ENABLED=true` registers the webhook routes; `PAYSTACK_TRANSACTION_ROUTE=true` also registers the transaction route.

| Method | URI                           | Name                         | Registered when                       |
| ------ | ----------------------------- | ---------------------------- | ------------------------------------- |
| `POST` | `/paystack/webhook`           | `paystack.webhook.handle`    | `routes.enabled`                      |
| `POST` | `/paystack/webhook/{account}` | `paystack.webhook.account`   | `routes.enabled`                      |
| `GET`  | `/paystack/transaction/{id}`  | `paystack.transaction.fetch` | `routes.enabled` and `routes.transaction` |

The transaction route fetches any transaction on your Paystack account by id, with your secret key, and shows it to whoever opens the URL. Paystack's transaction ids are sequential, so anyone could read your customers' emails, amounts and card details by counting through them. Only turn it on behind middleware that checks the user may see that transaction (`routes.middleware.transaction.fetch`).

## Upgrading from 0.3

- **Routes are off by default.** Set `PAYSTACK_ROUTES_ENABLED=true`, or Paystack's webhooks to `/paystack/webhook` get a 404. A published config that still says `'enabled' => true` keeps them on.
- **The transaction route `GET /paystack/transaction/{id}` is off even when routes are on.** It showed any transaction to anyone; see [Routes](#routes). Set `PAYSTACK_TRANSACTION_ROUTE=true` (or `routes.transaction` in a published config) to keep it.
- **Requires `faridibin/paystack-php` ^0.5.** Dates in `toArray()` are now ISO 8601 with their offset, and responses no longer throw when Paystack adds fields; see its upgrade notes.
- **New `webhooks` config block:** `ips`, `account_parameter` and `failure_status`. A published config without it uses Paystack's IPs, `{account}` and 403, as before.
- **New `Paystack::verifyWebhook()`** to check a webhook on a route of your own.
- **The webhook middleware checks the caller's IP before the signature on every route**, not only on workspace routes. A request that fails both is now rejected as "IP not whitelisted" instead of "Invalid signature"; the status is the same.
- **`ValidateWebhookSignature`'s constructor** takes a `WebhookVerifier` instead of the container. This only matters if you construct it yourself.

## Upgrading from 0.2

- **Requests now go through Laravel's HTTP client.** If your tests call `Http::preventStrayRequests()`, Paystack calls are now blocked unless faked, which is usually what you want. Global HTTP middleware you register also applies to Paystack calls.
- **Requires `faridibin/paystack-php` ^0.4**, which changes how errors are typed; see its upgrade notes.
- **No secret key is no longer an error.** With `PAYSTACK_SECRET_KEY` empty, the facade used to fail as soon as it was resolved; it now works for public endpoints and throws `MissingSecretKeyException` for anything else.
- **Default timeouts.** Requests now time out after 30s (10s to connect) instead of waiting forever. Set `PAYSTACK_TIMEOUT=0` to restore the old behaviour.
- **New config keys** (`base_url`, `timeout`, `connect_timeout`, `retries`, `retry_delay`, `throw`). If you published the config, the defaults apply until you add them; see the published file in this package for the full block.
- **New route** `POST /paystack/webhook/{account}` for workspaces' own Paystack accounts. It rejects everything until you register a resolver, so it is safe to leave in place if you don't need it. If your app already uses that path, set `routes.enabled` to `false` and register the package's routes yourself (see "Custom webhook handling").
- **Webhook events** have a new optional `account` property (null on the default route). Code that constructs them with just `$data` keeps working.
- **New `BankTransferRejectedEvent`** for `bank.transfer.rejected`, which Paystack sends when a Pay with Transfer or Pesalink payment is rejected. Before, the package rejected that webhook with a 422, so Paystack kept retrying it. If your controller extends the package's and already defines `onBankTransferRejected()`, yours still runs instead, but its signature must now be compatible with `onBankTransferRejected(array $payload): Response`.
- **Webhook events this package doesn't know get a 200 instead of a 422**, so Paystack stops retrying them. `WebhookReceived` fires for them with `event` set to `null`, so `WebhookReceived::$event` and `WebhookHandled::$event` are now nullable; check for null before using them. Both events also gain `eventName`, the name Paystack sent. A webhook with no `event` field still gets a 422.
- **The default `paystack.currency` is now GHS** (it was NGN). The package itself never sends it, but if your app reads `config('paystack.currency')` without setting `PAYSTACK_CURRENCY`, set `PAYSTACK_CURRENCY=NGN` to keep NGN.

## Changelog

Every release is listed in [CHANGELOG.md](CHANGELOG.md).

## Testing

```bash
composer test
```

## License

MIT
