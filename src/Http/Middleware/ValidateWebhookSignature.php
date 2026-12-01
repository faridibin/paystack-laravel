<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Http\Middleware;

use Closure;
use Faridibin\Paystack\Exceptions\PaystackException;
use Faridibin\PaystackLaravel\Webhooks\WebhookVerifier;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Middleware that validates incoming Paystack webhook requests.
 *
 * Verifies the HMAC-SHA512 signature using the `X-Paystack-Signature` header
 * and checks that the request originates from a Paystack whitelisted IP address.
 *
 * On a route without an account parameter the signature is checked against
 * config('paystack.secret_key'). On a route with one (e.g. /paystack/webhook/{account},
 * see config('paystack.webhooks.account_parameter')) it is checked against that
 * account's own key, found through the WebhookSecretResolver. Unknown accounts,
 * accounts without a key and a missing resolver are all rejected exactly like a
 * bad signature.
 *
 * A rejected request gets config('paystack.webhooks.failure_status'): 403 by
 * default, or e.g. 200 to answer silently so the sender stops retrying.
 *
 * @throws \Symfony\Component\HttpKernel\Exception\HttpException
 */
class ValidateWebhookSignature
{
    /**
     * Create the middleware.
     *
     * @param WebhookVerifier $verifier Checks the request's IP and signature
     */
    public function __construct(
        private readonly WebhookVerifier $verifier
    ){
            //
    }

    /**
     * Handle an incoming request.
     *
     * @param Request $request The incoming webhook request
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->verifier->validate($request);
        } catch (PaystackException $exception) {
            return $this->reject($exception);
        }

        return $next($request);
    }

    /**
     * Answer a rejected webhook with config('paystack.webhooks.failure_status').
     *
     * Below 400 the response is empty with that status. From 400 an HttpException
     * is thrown with the reason, so the app's exception handler renders it; 403 is
     * an AccessDeniedHttpException, as before the status could be configured. Any
     * value that is not an HTTP status gives 403.
     *
     * @param PaystackException $exception Why the request was rejected
     * @return Response
     * @throws HttpException When the status is 400 or above.
     */
    private function reject(PaystackException $exception): Response
    {
        $status = (int) config('paystack.webhooks.failure_status', 403);

        if ($status < 100 || $status > 599) {
            $status = 403;
        }

        if ($status < 400) {
            return new Response('', $status);
        }

        if ($status === 403) {
            throw new AccessDeniedHttpException($exception->getMessage(), $exception);
        }

        throw new HttpException($status, $exception->getMessage(), $exception);
    }
}
