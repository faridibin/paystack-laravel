<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Events;

use Faridibin\Paystack\Enums\WebhookEvent;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched immediately when any Paystack webhook request is received and validated.
 *
 * This event fires before any event-specific handling occurs, including for events
 * this package doesn't know yet. Use this to log or audit all incoming webhook events.
 */
class WebhookReceived
{
    use Dispatchable, SerializesModels;

    /**
     * The event name Paystack sent, e.g. "charge.success".
     *
     * @var string|null
     */
    public ?string $eventName;

    /**
     * Create a new WebhookReceived instance.
     *
     * @param WebhookEvent|null $event The webhook event type, or null for an event this package doesn't know
     * @param array $data The raw webhook payload data from Paystack
     * @param string|null $account The {account} segment of the webhook URL (e.g. a workspace id); null for your own account
     * @param string|null $eventName The event name Paystack sent; defaults to the value of $event
     */
    public function __construct(
        public ?WebhookEvent $event,
        public array $data,
        public ?string $account = null,
        ?string $eventName = null,
    ) {
        $this->eventName = $eventName ?? $event?->value;
    }
}
