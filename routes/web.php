<?php

use Faridibin\PaystackLaravel\Http\Controllers\{WebhookController, TransactionController};
use Illuminate\Support\Facades\Route;

if (config('paystack.routes.enabled')) {
    Route::group([
        'prefix' => 'paystack',
        'as' => 'paystack.',
    ], function () {
        if (config('paystack.routes.transaction', false)) {
            Route::get('transaction/{id}', [TransactionController::class, 'fetch'])->name('transaction.fetch');
        }

        Route::post('webhook', [WebhookController::class, 'handle'])->name('webhook.handle');
        Route::post('webhook/{account}', [WebhookController::class, 'handle'])
            ->where('account', '[A-Za-z0-9_-]{1,191}')
            ->name('webhook.account');
    });
}
