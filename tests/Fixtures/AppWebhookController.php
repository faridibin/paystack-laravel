<?php

namespace Tests\Fixtures;

use Faridibin\PaystackLaravel\Http\Controllers\WebhookController;
use Symfony\Component\HttpFoundation\Response;

/**
 * An app's own webhook controller: reads the account in a handler, and handles an
 * event the package doesn't know (direct_debit.authorization.created).
 */
final class AppWebhookController extends WebhookController
{
    /**
     * The account seen in the webhook.
     */
    public static ?string $seenAccount = 'unset';

    /**
     * The reference from an unknown webhook event.
     */
    public static ?string $handledUnknown = null;

    /**
     * Record the reference from a direct debit webhook, an event the package doesn't know.
     *
     * @param array $payload The webhook event data from Paystack
     * @return Response
     */
    protected function onDirectDebitAuthorizationCreated(array $payload): Response
    {
        self::$handledUnknown = $payload['reference'] ?? null;

        return $this->successMethod();
    }

    /**
     * Record the account the webhook was sent for, then respond as usual.
     *
     * @param array $payload The webhook event data from Paystack
     * @return Response
     */
    protected function onChargeSuccess(array $payload): Response
    {
        self::$seenAccount = $this->webhookAccount();

        return $this->successMethod();
    }
}
