<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Webhooks;

use Faridibin\Paystack\Exceptions\PaystackException;
use Faridibin\Paystack\Webhook;
use Faridibin\PaystackLaravel\Contracts\WebhookSecretResolver;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;

/**
 * Checks that a request is a genuine Paystack webhook.
 *
 * The ValidateWebhookSignature middleware uses it, and so can an app that takes
 * webhooks on a route of its own and decides the response itself:
 *
 *     if (! Paystack::verifyWebhook($request, $tenant->paystack_secret_key)) {
 *         return response()->noContent();
 *     }
 */
final class WebhookVerifier
{
    /**
     * Create the verifier.
     *
     * @param Container $container The container used to look up the app's WebhookSecretResolver
     */
    public function __construct(private readonly Container $container)
    {
        //
    }

    /**
     * Whether the request is a genuine Paystack webhook.
     *
     * @param Request $request The incoming webhook request
     * @param string|null $secretKey The secret key of the account the webhook is for; null looks it up as validate() does
     * @return bool
     */
    public function verify(Request $request, #[\SensitiveParameter] ?string $secretKey = null): bool
    {
        try {
            $this->validate($request, $secretKey);
        } catch (PaystackException) {
            return false;
        }

        return true;
    }

    /**
     * Check that the request is a genuine Paystack webhook: a POST with an
     * X-Paystack-Signature header, from one of Paystack's IP addresses (see
     * config('paystack.webhooks.ips')), signed with the account's secret key.
     *
     * Without a $secretKey, the key is the one the WebhookSecretResolver returns
     * when the route names an account (see WebhookAccount), or
     * config('paystack.secret_key') when it does not. The IP is checked first, so
     * the app's key lookup only ever runs for requests from Paystack.
     *
     * @param Request $request The incoming webhook request
     * @param string|null $secretKey The secret key of the account the webhook is for
     * @return void
     * @throws PaystackException With the reason the request was rejected.
     */
    public function validate(Request $request, #[\SensitiveParameter] ?string $secretKey = null): void
    {
        if (!$request->isMethod('POST') || !$request->hasHeader('X-Paystack-Signature')) {
            throw new PaystackException('Invalid request method or missing signature');
        }

        Webhook::isIpWhitelisted((string) $request->ip(), $this->ips());

        Webhook::validateSignature(
            $request->getContent(),
            (string) $request->header('X-Paystack-Signature'),
            $secretKey ?? $this->secretFor($request)
        );
    }

    /**
     * The secret key for the request: the account's key through the app's
     * resolver, or the app's own key when the route names no account.
     *
     * A missing resolver or key throws the same "Invalid signature" message as a
     * signature mismatch, so the URL cannot be used to find out which accounts
     * exist or have a key.
     *
     * @param Request $request The incoming webhook request
     * @return string
     * @throws PaystackException When there is no resolver or no key for the account.
     */
    private function secretFor(Request $request): string
    {
        $account = WebhookAccount::from($request);

        if ($account === null) {
            return (string) config('paystack.secret_key');
        }

        $secret = $this->container->bound(WebhookSecretResolver::class)
            ? $this->container->make(WebhookSecretResolver::class)->resolve($account, $request)
            : null;

        if (!\is_string($secret) || trim($secret) === '') {
            throw new PaystackException('Invalid signature');
        }

        return $secret;
    }

    /**
     * The IP addresses webhooks are accepted from, from config('paystack.webhooks.ips'):
     * an array, or a comma-separated string. Null when unset, so Paystack's own
     * list applies.
     *
     * @return array<string>|null
     */
    private function ips(): ?array
    {
        $ips = config('paystack.webhooks.ips');

        return match (true) {
            \is_array($ips) => $ips,
            \is_string($ips) && trim($ips) !== '' => explode(',', $ips),
            default => null,
        };
    }
}
