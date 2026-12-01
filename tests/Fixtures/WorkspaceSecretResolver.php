<?php

namespace Tests\Fixtures;

use Faridibin\PaystackLaravel\Contracts\WebhookSecretResolver;
use Illuminate\Http\Request;

/**
 * A resolver an app might bind in a service provider.
 */
final class WorkspaceSecretResolver implements WebhookSecretResolver
{
    /**
     * Each workspace's own Paystack key, keyed by the {account} URL segment.
     */
    public const KEYS = ['42' => 'sk_live_workspace42secret', 'acme-ltd' => 'sk_live_acmesecret'];

    /**
     * Look up the workspace's key from KEYS.
     *
     * @param string $account The {account} segment of the webhook URL
     * @param Request $request The incoming webhook request
     * @return string|null
     */
    public function resolve(string $account, Request $request): ?string
    {
        return self::KEYS[$account] ?? null;
    }
}
