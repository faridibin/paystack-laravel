<?php

namespace Tests\Fixtures;

use Faridibin\PaystackLaravel\Facades\Paystack;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The recommended pattern: queue the workspace id, look the key up in handle().
 */
final class VerifyWorkspacePayment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /**
     * Create the job with only the workspace id, never its secret key.
     *
     * @param int $workspaceId The workspace whose key is looked up when the job runs
     * @param string $reference The transaction reference to verify
     */
    public function __construct(public int $workspaceId, public string $reference)
    {
    }

    /**
     * Look up the workspace's key and verify the transaction with it.
     */
    public function handle(): void
    {
        Paystack::using(WorkspaceKeys::for($this->workspaceId))
            ->transactions()
            ->verify($this->reference);
    }
}
