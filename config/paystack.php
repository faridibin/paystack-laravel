<?php

use Faridibin\Paystack\Enums\Currency;
use Faridibin\PaystackLaravel\Http\Middleware\ValidateWebhookSignature;
use Faridibin\PaystackLaravel\PaystackServices;

return  [

    /*
    |--------------------------------------------------------------------------
    | Paystack Secret Key
    |--------------------------------------------------------------------------
    |
    | Your own Paystack account's secret key, used by the Paystack facade and
    | the `paystack` container binding. To call Paystack with another key
    | (e.g. a workspace's own key) use Paystack::using($secretKey), which
    | never changes this default.
    |
    | Leave it empty to run keyless: Paystack's public endpoints (banks,
    | countries, states, card BINs) still work, and any other call throws
    | MissingSecretKeyException.
    |
    */

    'secret_key' => env('PAYSTACK_SECRET_KEY'),

    /*
    |--------------------------------------------------------------------------
    | HTTP Transport
    |--------------------------------------------------------------------------
    |
    | Requests go through Laravel's HTTP client, so Http::fake() works in
    | your tests. Timeouts are in seconds (0 waits forever).
    |
    | `retries` is the number of extra attempts after a failure. Only failures
    | that cannot have been processed twice are retried: 429 for any request,
    | and connection errors or 5xx for GET requests only. A POST that timed
    | out (a charge, a transfer) is never resent. `retry_delay` is the first
    | delay in milliseconds and doubles on each retry.
    |
    | With `throw` on, failed calls throw typed exceptions (ApiException and
    | subclasses) carrying Paystack's message and HTTP status. With it off,
    | they return a failed Response; call ->throw() on it to opt in per call.
    |
    */

    'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),

    'timeout' => env('PAYSTACK_TIMEOUT', 30),

    'connect_timeout' => env('PAYSTACK_CONNECT_TIMEOUT', 10),

    'retries' => env('PAYSTACK_RETRIES', 0),

    'retry_delay' => env('PAYSTACK_RETRY_DELAY', 200),

    'throw' => env('PAYSTACK_THROW', false),

    /*
    |--------------------------------------------------------------------------
    | Paystack Default Currency
    |--------------------------------------------------------------------------
    |
    | Your app's default currency, for your own code to read with
    | config('paystack.currency'). The package does not send it: when a request
    | has no currency, Paystack uses the currency of the account the secret key
    | belongs to, so each workspace's key keeps its own currency.
    |
    */

    'currency' => env('PAYSTACK_CURRENCY', Currency::GHS->value),

    /*
    |--------------------------------------------------------------------------
    | Enabled Services
    |--------------------------------------------------------------------------
    |
    | The services available on every client (the facade, Paystack::using()
    | and PaystackFactory::make()). All of them are on by default, including
    | `miscellaneous` (listBanks, listCountries, listStates) and `verification`
    | (resolveAccount, resolveCardBin, validateAccount).
    |
    | If you published this file from an older version, make sure these two
    | lines are present to switch them on:
    |
    |     PaystackServices::verification(),
    |     PaystackServices::miscellaneous(),
    |
    | Pass `false` to switch a service off, e.g. PaystackServices::balance(false),
    | or pass an array to a group to enable only some of its services.
    |
    */

    'services' => [
        PaystackServices::commerce([
            'products' => true,
            'paymentPages' => true,
        ]),
        PaystackServices::payments([
            'transactions' => true,
            'splits' => true,
            'applepay' => true,
            'bulkCharges' => true,
            'charge' => true,
            'customers' => true,
            'disputes' => true,
            'paymentRequests' => true,
            'refunds' => true,
            'settlements' => true,
            'subaccounts' => true,
            'terminal' => true,
            'dedicatedAccount' => true,
        ]),
        PaystackServices::recurring([
            'plans' => true,
            'subscriptions' => true,
        ]),
        PaystackServices::transfers([
            'transfers' => true,
            'recipients' => true,
            'control' => true,
        ]),
        PaystackServices::integration(),
        PaystackServices::verification(),
        PaystackServices::miscellaneous(),
        PaystackServices::balance(),
        PaystackServices::virtualTerminal(),
        PaystackServices::directDebit(),
        PaystackServices::storefront(),
        PaystackServices::order(),
    ],

    /*
    |--------------------------------------------------------------------------
    | Paystack Routes
    |--------------------------------------------------------------------------
    |
    | The package's routes are off by default.
    |
    | `enabled` registers the webhook routes: POST /paystack/webhook for your
    | own Paystack account and POST /paystack/webhook/{account} for accounts
    | that use their own keys.
    |
    | `transaction` also registers GET /paystack/transaction/{id}, which shows
    | any transaction on your Paystack account to whoever opens it. Only turn
    | it on behind middleware that checks the user may see that transaction.
    |
    */

    'routes' => [

        'enabled' => env('PAYSTACK_ROUTES_ENABLED', false),

        'transaction' => env('PAYSTACK_TRANSACTION_ROUTE', false),

        /*
        |--------------------------------------------------------------------------
        | Route Middleware
        |--------------------------------------------------------------------------
        |
        | This value is an array of middleware that will be applied to the Paystack
        | routes. You can add your own middleware to this array if you want to
        | apply them to the Paystack routes.
        |
        */

        'middleware' => [

            'transaction.fetch' => [
                'web'
            ],

            'webhook.handle' => [
                ValidateWebhookSignature::class
            ]
        ]
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | `ips` is the list of addresses webhooks are accepted from. Leave it empty
    | to use the addresses in Paystack's docs; set a comma-separated list to
    | accept new ones before this package is updated.
    |
    | `account_parameter` is the route parameter that names the account a
    | webhook is for; its value is passed to your WebhookSecretResolver. The
    | package's own route uses {account}. Change it if your route uses another
    | name, e.g. 'tenant' for /webhooks/paystack/{tenant}.
    |
    | `failure_status` is the response to a webhook that fails verification:
    | 403 by default. Set 200 to answer silently, so the sender stops retrying.
    |
    */

    'webhooks' => [

        'ips' => env('PAYSTACK_WEBHOOK_IPS'),

        'account_parameter' => 'account',

        'failure_status' => env('PAYSTACK_WEBHOOK_FAILURE_STATUS', 403),

    ],

];
