<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Webhooks;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * Reads the {account} segment of a webhook URL.
 *
 * The raw URL value is used even if the app binds a model to `account`, so the
 * secret resolver and event listeners always receive the same string.
 */
final class WebhookAccount
{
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

        if (!$route instanceof Route || !$route->hasParameter(self::PARAMETER)) {
            return null;
        }

        $account = $route->originalParameter(self::PARAMETER);

        return \is_string($account) && $account !== '' ? $account : null;
    }
}
