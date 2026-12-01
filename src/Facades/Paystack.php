<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Facades;

use Closure;
use Faridibin\Paystack\Paystack as PaystackSDK;
use Faridibin\PaystackLaravel\Contracts\WebhookSecretResolver;
use Faridibin\PaystackLaravel\PaystackFactory;
use Faridibin\PaystackLaravel\Webhooks\CallbackSecretResolver;
use Faridibin\PaystackLaravel\Webhooks\WebhookVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;

/**
 * Paystack Laravel Facade.
 *
 * Static calls go to the default SDK instance, built from config('paystack.secret_key').
 * Use Paystack::using($secretKey) for any other key (e.g. a workspace's own key) and
 * Paystack::keyless() for Paystack's public endpoints; both return a new, isolated
 * instance and leave the default untouched.
 *
 * @method static bool hasSecretKey()
 * @method static \Faridibin\Paystack\Contracts\ClientInterface getClient()
 *
 * @method static \Faridibin\Paystack\Services\Commerce\PaymentPages paymentPages()
 * @method static \Faridibin\Paystack\Services\Commerce\Products products()
 *
 * @method static \Faridibin\Paystack\Services\Payments\Transactions\Transactions transactions()
 * @method static \Faridibin\Paystack\Services\Payments\Transactions\Splits splits()
 * @method static \Faridibin\Paystack\Services\Payments\ApplePay applepay()
 * @method static \Faridibin\Paystack\Services\Payments\BulkCharges bulkCharges()
 * @method static \Faridibin\Paystack\Services\Payments\Charge charge()
 * @method static \Faridibin\Paystack\Services\Payments\Customers customers()
 * @method static \Faridibin\Paystack\Services\Payments\DedicatedAccount dedicatedAccount()
 * @method static \Faridibin\Paystack\Services\Payments\Disputes disputes()
 * @method static \Faridibin\Paystack\Services\Payments\PaymentRequests paymentRequests()
 * @method static \Faridibin\Paystack\Services\Payments\Refunds refunds()
 * @method static \Faridibin\Paystack\Services\Payments\Settlements settlements()
 * @method static \Faridibin\Paystack\Services\Payments\Subaccounts subaccounts()
 * @method static \Faridibin\Paystack\Services\Payments\Terminal terminal()
 *
 * @method static \Faridibin\Paystack\Services\Recurring\Plans plans()
 * @method static \Faridibin\Paystack\Services\Recurring\Subscriptions subscriptions()
 *
 * @method static \Faridibin\Paystack\Services\Transfers\Transfers transfers()
 * @method static \Faridibin\Paystack\Services\Transfers\Control control()
 * @method static \Faridibin\Paystack\Services\Transfers\Recipients recipients()
 *
 * @method static \Faridibin\Paystack\Services\Balance balance()
 * @method static \Faridibin\Paystack\Services\DirectDebit directDebit()
 * @method static \Faridibin\Paystack\Services\Integration integration()
 * @method static \Faridibin\Paystack\Services\Miscellaneous miscellaneous()
 * @method static \Faridibin\Paystack\Services\Order order()
 * @method static \Faridibin\Paystack\Services\Storefront storefront()
 * @method static \Faridibin\Paystack\Services\Verification verification()
 * @method static \Faridibin\Paystack\Services\VirtualTerminal virtualTerminal()
 *
 * @method static \Faridibin\Paystack\Health health()
 *
 * @see \Faridibin\Paystack\Paystack
 */
class Paystack extends Facade
{
    /**
     * Get the registered name of the component.
     *
     * @return string
     */
    protected static function getFacadeAccessor(): string
    {
        return 'paystack';
    }

    /**
     * A client for the given secret key, e.g. the key a workspace entered in the app.
     *
     *     Paystack::using($workspace->paystack_secret_key)->transactions()->verify($reference);
     *
     * Returns a new, fully registered instance every time; the default instance
     * behind the facade is not changed. Null (or blank) gives a keyless client.
     *
     * @param string|null $secretKey The Paystack secret key; null for a keyless client
     * @return PaystackSDK
     */
    public static function using(#[\SensitiveParameter] ?string $secretKey): PaystackSDK
    {
        return static::getFacadeApplication()->make(PaystackFactory::class)->make($secretKey);
    }

    /**
     * A client with no secret key, for Paystack's public endpoints
     * (GET /bank, /country, /address_verification/states, /decision/bin/{bin}).
     *
     *     Paystack::keyless()->miscellaneous()->listBanks('nigeria');
     *
     * @return PaystackSDK
     */
    public static function keyless(): PaystackSDK
    {
        return static::using(null);
    }

    /**
     * Whether the request is a genuine Paystack webhook: a POST from one of
     * Paystack's IP addresses, signed with the account's secret key. Never throws,
     * so a route of your own can answer a bad request however it likes.
     *
     *     if (! Paystack::verifyWebhook($request, $tenant->paystack_secret_key)) {
     *         return response()->noContent();
     *     }
     *
     * Without a key, the key is looked up as the webhook middleware does: through
     * resolveWebhookSecretUsing() when the route names an account, otherwise
     * config('paystack.secret_key').
     *
     * @param Request $request The incoming webhook request
     * @param string|null $secretKey The secret key of the account the webhook is for
     * @return bool
     */
    public static function verifyWebhook(Request $request, #[\SensitiveParameter] ?string $secretKey = null): bool
    {
        return static::getFacadeApplication()->make(WebhookVerifier::class)->verify($request, $secretKey);
    }

    /**
     * Tell the package how to find the secret key for webhooks sent to
     * /paystack/webhook/{account}, i.e. from a workspace's own Paystack account.
     * On a route of your own, the account is the parameter named in
     * config('paystack.webhooks.account_parameter').
     *
     *     Paystack::resolveWebhookSecretUsing(
     *         fn (string $account) => Workspace::find($account)?->paystack_secret_key
     *     );
     *
     * Call it in a service provider's boot(). The callback receives the {account}
     * URL segment and the request, runs before the signature is checked (treat
     * $account as untrusted, keep it cheap) and returns the key, or null to reject.
     *
     * @param Closure(string $account, \Illuminate\Http\Request $request): ?string $callback
     */
    public static function resolveWebhookSecretUsing(Closure $callback): void
    {
        static::getFacadeApplication()->instance(WebhookSecretResolver::class, new CallbackSecretResolver($callback));
    }
}
