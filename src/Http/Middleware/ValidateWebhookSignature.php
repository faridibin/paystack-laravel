<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Http\Middleware;

use Closure;
use Faridibin\Paystack\Exceptions\PaystackException;
use Faridibin\Paystack\Webhook;
use Faridibin\PaystackLaravel\Contracts\WebhookSecretResolver;
use Faridibin\PaystackLaravel\Webhooks\WebhookAccount;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Middleware that validates incoming Paystack webhook requests.
 *
 * Verifies the HMAC-SHA512 signature using the `X-Paystack-Signature` header
 * and checks that the request originates from a Paystack whitelisted IP address.
 *
 * On the default route the signature is checked against config('paystack.secret_key').
 * On a route with an {account} segment (e.g. /paystack/webhook/{account}) it is checked
 * against that account's own key, found through the WebhookSecretResolver. Unknown
 * accounts, accounts without a key and a missing resolver are all rejected exactly
 * like a bad signature.
 *
 * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
 */
class ValidateWebhookSignature
{
    /**
     * Create the middleware.
     *
     * @param Container $container The container used to look up the app's WebhookSecretResolver
     */
    public function __construct(
        private readonly Container $container
    ){
            //
    }

    /**
     * Handle an incoming request.
     *
     * A webhook for your own Paystack account is checked against config('paystack.secret_key').
     * A webhook for a workspace's own account has its IP checked first, so the app's key
     * lookup only ever runs for requests from Paystack.
     *
     * @param Request $request The incoming webhook request
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->isMethod('POST') || !$request->hasHeader('X-Paystack-Signature')) {
            throw new AccessDeniedHttpException('Invalid request method or missing signature');
        }

        $signature = (string) $request->header('X-Paystack-Signature');
        $account = WebhookAccount::from($request);

        try {
            if ($account === null) {
                Webhook::validateSignature($request->getContent(), $signature, (string) config('paystack.secret_key'))
                    ->isIpWhitelisted((string) $request->ip());
            } else {
                Webhook::isIpWhitelisted((string) $request->ip());
                Webhook::validateSignature($request->getContent(), $signature, $this->secretFor($account, $request));
            }
        } catch (PaystackException $exception) {
            throw new AccessDeniedHttpException($exception->getMessage(), $exception);
        }

        return $next($request);
    }

    /**
     * The secret key for the account, via the app's resolver.
     *
     * A missing resolver or key throws the same "Invalid signature" message as a
     * signature mismatch, so the URL cannot be used to find out which accounts
     * exist or have a key.
     *
     * @param string $account The {account} URL segment (untrusted)
     * @param Request $request The incoming webhook request
     * @return string
     * @throws PaystackException When there is no resolver or no key for the account.
     */
    private function secretFor(string $account, Request $request): string
    {
        $secret = $this->container->bound(WebhookSecretResolver::class)
            ? $this->container->make(WebhookSecretResolver::class)->resolve($account, $request)
            : null;

        if (!\is_string($secret) || trim($secret) === '') {
            throw new PaystackException('Invalid signature');
        }

        return $secret;
    }
}
