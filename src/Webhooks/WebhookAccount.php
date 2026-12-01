<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Webhooks;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * Reads the account a webhook was sent for from its route.
 *
 * The account is the route parameter named in config('paystack.webhooks.account_parameter')
 * (e.g. {tenant} in /webhooks/paystack/{tenant}), or {account}, the parameter on the
 * package's own /paystack/webhook/{account} route.
 *
 * The raw URL value is used even if the app binds a model to the parameter, so the
 * secret resolver and event listeners always receive the same string.
 */
final class WebhookAccount
{
    /**
     * The route parameter on the package's own route, and the default.
     */
    public const PARAMETER = 'account';

    /**
     * The account the webhook was sent for, or null for the default
     * /paystack/webhook route (your own Paystack account).
     *
     * @param Request $request The incoming webhook request
     * @return string|null
     */
    public static function from(Request $request): ?string
    {
        $route = $request->route();

        if (!$route instanceof Route) {
            return null;
        }

        foreach (self::parameters() as $parameter) {
            if ($route->hasParameter($parameter)) {
                $account = $route->originalParameter($parameter);

                return \is_string($account) && $account !== '' ? $account : null;
            }
        }

        return null;
    }

    /**
     * The route parameters that can name the account: the configured one first,
     * then {account}.
     *
     * @return list<string>
     */
    private static function parameters(): array
    {
        $configured = config('paystack.webhooks.account_parameter');

        return \is_string($configured) && $configured !== '' && $configured !== self::PARAMETER
            ? [$configured, self::PARAMETER]
            : [self::PARAMETER];
    }
}
