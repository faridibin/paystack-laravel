<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Contracts;

use Illuminate\Http\Request;

/**
 * Finds the secret key that signed a webhook sent to /paystack/webhook/{account}, or
 * to a route of your own whose account parameter is named in
 * config('paystack.webhooks.account_parameter').
 *
 * Paystack signs each account's webhooks with that account's own secret key, so
 * when workspaces connect their own Paystack accounts, each webhook has to be
 * checked against the key of the workspace it is for.
 *
 * Bind an implementation in a service provider, or register a closure with
 * Paystack::resolveWebhookSecretUsing().
 *
 * resolve() runs BEFORE the signature is checked: treat $account as untrusted
 * input, keep the lookup cheap and free of side effects. It only runs for
 * requests from Paystack's whitelisted IP addresses.
 */
interface WebhookSecretResolver
{
    /**
     * The secret key of the account a webhook was sent for.
     *
     * @param string $account The account segment of the webhook URL, e.g. a workspace id.
     * @param Request $request The incoming webhook request (signature not yet verified).
     * @return string|null The secret key for that account, or null if it is unknown or has none.
     */
    public function resolve(string $account, Request $request): ?string;
}
