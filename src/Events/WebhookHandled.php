<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Events;

use Faridibin\Paystack\Enums\WebhookEvent;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched after a Paystack webhook event has been successfully handled.
 *
 * This event fires after the specific event handler method has been called.
 * The `$event` will be null if the event type was not recognized, which happens
 * when your own controller defines a handler for an event this package doesn't know.
 */
class WebhookHandled
{
    use Dispatchable, SerializesModels;

    /**
     * The event name Paystack sent, e.g. "charge.success".
     *
     * @var string|null
     */
    public ?string $eventName;

    /**
     * Create a new WebhookHandled instance.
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
