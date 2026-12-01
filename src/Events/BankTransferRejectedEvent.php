<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched when Paystack fires a `bank.transfer.rejected` webhook event.
 *
 * Listen to this event to handle a Pay with Transfer or Pesalink payment that was
 * rejected because the customer sent an incorrect amount or was flagged by
 * Paystack's fraud checks. The `$data` property contains the raw payload from Paystack.
 *
 * @see https://paystack.com/docs/payments/payment-channels/
 */
class BankTransferRejectedEvent
{
    use Dispatchable, SerializesModels;

    /**
     * Create a new BankTransferRejectedEvent instance.
     *
     * @param array $data The raw webhook payload data from Paystack
     * @param string|null $account The {account} segment of the webhook URL (e.g. a workspace id); null for your own account
     */
    public function __construct(
        public array $data,
        public ?string $account = null,
    ) {
        //
    }
}
