<?php

use Faridibin\PaystackLaravel\Facades\Paystack;
use Illuminate\Http\Client\Request;

uses(Tests\TestCase::class)->in('Feature', 'Unit');

/**
 * A Paystack-shaped JSON body.
 *
 * @param mixed $data The `data` field
 * @param string $message The `message` field
 * @param bool $status The `status` field
 * @return array
 */
function paystackBody(mixed $data = [], string $message = 'Request successful', bool $status = true): array
{
    return ['status' => $status, 'message' => $message, 'data' => $data];
}

/**
 * The Authorization header Laravel recorded for a faked request ('' when none).
 *
 * @param Request $request The recorded HTTP client request
 * @return string
 */
function authHeader(Request $request): string
{
    return $request->header('Authorization')[0] ?? '';
}

/**
 * Rebuild the default `paystack` singleton after changing config in a test.
 */
function refreshDefaultPaystack(): void
{
    app()->forgetInstance('paystack');
    Paystack::clearResolvedInstance('paystack');
}
