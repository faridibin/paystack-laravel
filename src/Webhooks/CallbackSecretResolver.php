<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Webhooks;

use Closure;
use Faridibin\PaystackLaravel\Contracts\WebhookSecretResolver;
use Illuminate\Http\Request;

/**
 * Adapts a closure registered with Paystack::resolveWebhookSecretUsing().
 */
final class CallbackSecretResolver implements WebhookSecretResolver
{
    /**
     * @param Closure(string, Request): ?string $callback
     */
    public function __construct(private readonly Closure $callback)
    {
        //
    }

    /**
     * Run the registered closure for the account.
     * A non-string or blank result is treated as no key.
     *
     * @param string $account The {account} segment of the webhook URL, e.g. a workspace id
     * @param Request $request The incoming webhook request (signature not yet verified)
     * @return string|null
     */
    public function resolve(string $account, Request $request): ?string
    {
        $secret = ($this->callback)($account, $request);

        return \is_string($secret) && trim($secret) !== '' ? $secret : null;
    }
}
