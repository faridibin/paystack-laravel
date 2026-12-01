<?php

/**
 * Point 6: configurable timeouts and retries; Paystack errors mapped to typed
 * exceptions carrying Paystack's message and HTTP status; the secret key never
 * appears in an exception or a log line.
 */

use Faridibin\Paystack\Exceptions\ApiException;
use Faridibin\Paystack\Exceptions\AuthenticationException;
use Faridibin\Paystack\Exceptions\ConnectionException;
use Faridibin\Paystack\Exceptions\NotFoundException;
use Faridibin\Paystack\Exceptions\PaystackException;
use Faridibin\Paystack\Exceptions\RateLimitException;
use Faridibin\Paystack\Exceptions\ServerErrorException;
use Faridibin\Paystack\Exceptions\ValidationException;
use Faridibin\PaystackLaravel\Facades\Paystack;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const LEAKY_KEY = 'sk_live_mustNeverLeak987';


it('uses sensible default timeouts', function () {
    $options = Paystack::getClient()->request('GET')->getOptions();

    expect($options['timeout'])->toEqual(30)
        ->and($options['connect_timeout'])->toEqual(10);
});

it('reads timeouts from config, including string values from .env', function () {
    config(['paystack.timeout' => '12', 'paystack.connect_timeout' => '3']);

    $options = Paystack::using('sk_test_x')->getClient()->request('GET')->getOptions();

    expect($options['timeout'])->toEqual(12)
        ->and($options['connect_timeout'])->toEqual(3);
});

it('reads the base URL from config', function () {
    config(['paystack.base_url' => 'https://paystack.proxy.test']);
    Http::fake(['paystack.proxy.test/*' => Http::response(paystackBody())]);

    Paystack::using('sk_test_x')->balance()->fetch();

    Http::assertSent(fn (Request $r) => $r->url() === 'https://paystack.proxy.test/balance');
});


it('does not retry by default', function () {
    Http::fake(['api.paystack.co/*' => Http::sequence()->push([], 503)->push(paystackBody())]);

    expect(Paystack::miscellaneous()->listCountries()->failed())->toBeTrue();
    Http::assertSentCount(1);
});

it('retries a GET after 5xx when retries are configured', function () {
    config(['paystack.retries' => 2, 'paystack.retry_delay' => 0]);
    Http::fake(['api.paystack.co/*' => Http::sequence()->push([], 503)->push([], 502)->push(paystackBody([]))]);

    expect(Paystack::using('sk_test_x')->miscellaneous()->listCountries()->successful())->toBeTrue();
    Http::assertSentCount(3);
});

it('retries a GET after a connection error', function () {
    config(['paystack.retries' => 1, 'paystack.retry_delay' => 0]);
    $attempts = 0;
    Http::fake(function (Request $request) use (&$attempts) {
        return ++$attempts === 1
            ? throw new ConnectException('cURL error 28: timed out', $request->toPsrRequest())
            : Http::response(paystackBody([]));
    });

    expect(Paystack::using('sk_test_x')->balance()->fetch()->successful())->toBeTrue()
        ->and($attempts)->toBe(2);
});

it('never retries a POST after 5xx, because Paystack may already have processed it', function () {
    config(['paystack.retries' => 3, 'paystack.retry_delay' => 0]);
    Http::fake(['api.paystack.co/*' => Http::sequence()->push([], 503)->push(paystackBody())]);

    $response = Paystack::using('sk_test_x')->transfers()->initiateTransfer(5000, 'RCP_x', 'ref_once');

    expect($response->getException())->toBeInstanceOf(ServerErrorException::class);
    Http::assertSentCount(1);
});

it('retries a POST after 429, because Paystack rejected it unprocessed', function () {
    config(['paystack.retries' => 1, 'paystack.retry_delay' => 0]);
    Http::fake(['api.paystack.co/*' => Http::sequence()->push(['message' => 'Slow down'], 429)->push(paystackBody(['transfer_code' => 'TRF_1']))]);

    expect(Paystack::using('sk_test_x')->transfers()->initiateTransfer(5000, 'RCP_x', 'ref_429')->successful())->toBeTrue();
    Http::assertSentCount(2);
});

it('stops after the configured number of retries and reports the last error', function () {
    config(['paystack.retries' => 2, 'paystack.retry_delay' => 0]);
    Http::fake(['api.paystack.co/*' => Http::response(['status' => false, 'message' => 'Down for maintenance'], 503)]);

    $response = Paystack::using('sk_test_x')->balance()->fetch();

    expect($response->getException()->getMessage())->toBe('Down for maintenance');
    Http::assertSentCount(3);
});


it('maps Paystack errors to typed exceptions with Paystack\'s message and HTTP status', function (int $status, string $class) {
    Http::fake(['api.paystack.co/*' => Http::response(['status' => false, 'message' => "Paystack says {$status}"], $status)]);

    $response = Paystack::transactions()->verify('ref_x');
    $e = $response->getException();

    expect($response->failed())->toBeTrue()
        ->and($response->getStatusCode())->toBe($status)
        ->and($e)->toBeInstanceOf($class)
        ->and($e)->toBeInstanceOf(ApiException::class)
        ->and($e->getMessage())->toBe("Paystack says {$status}")
        ->and($e->getStatusCode())->toBe($status)
        ->and($e->getMethod())->toBe('GET')
        ->and($e->getEndpoint())->toBe('/transaction/verify/ref_x');
})->with([
    [400, ValidationException::class],
    [401, AuthenticationException::class],
    [404, NotFoundException::class],
    [422, ValidationException::class],
    [429, RateLimitException::class],
    [500, ServerErrorException::class],
    [409, ApiException::class],
]);

it('throws the typed exception on demand with ->throw()', function () {
    Http::fake(['api.paystack.co/*' => Http::response(['status' => false, 'message' => 'Invalid key'], 401)]);

    expect(fn () => Paystack::balance()->fetch()->throw())
        ->toThrow(AuthenticationException::class, 'Invalid key');
});

it('throws immediately when paystack.throw is on', function () {
    config(['paystack.throw' => 'true']);
    Http::fake(['api.paystack.co/*' => Http::response(['status' => false, 'message' => 'Transaction reference not found'], 404)]);

    expect(fn () => Paystack::using('sk_test_x')->transactions()->verify('nope'))
        ->toThrow(NotFoundException::class, 'Transaction reference not found');
});

it('maps a connection failure to a ConnectionException without the query string', function () {
    Http::fake(fn (Request $request) => throw new ConnectException(
        'cURL error 28: Operation timed out for https://api.paystack.co/bank/resolve?account_number=0123456789&bank_code=058',
        $request->toPsrRequest(),
    ));

    $e = Paystack::verification()->resolveAccount('0123456789', '058')->getException();

    expect($e)->toBeInstanceOf(ConnectionException::class)
        ->and($e->getMessage())->toContain('Operation timed out')
        ->and($e->getMessage())->not->toContain('0123456789')
        ->and($e->getPrevious())->toBeNull();
});


it('redacts a secret key that appears in Paystack\'s error', function () {
    Http::fake(['api.paystack.co/*' => Http::response(['status' => false, 'message' => 'Key ' . LEAKY_KEY . ' is invalid', 'meta' => ['key' => LEAKY_KEY]], 401)]);

    $e = Paystack::using(LEAKY_KEY)->balance()->fetch()->getException();

    expect($e->getMessage())->toBe('Key [redacted] is invalid')
        ->and(json_encode($e->getResponseBody()))->not->toContain(LEAKY_KEY)
        ->and((string) $e)->not->toContain(LEAKY_KEY);
});

it('never writes the secret key to the log when a Paystack exception is reported', function () {
    $log = storage_path('logs/paystack-redaction-test.log');
    @unlink($log);
    config([
        'logging.default' => 'paystack_test',
        'logging.channels.paystack_test' => ['driver' => 'single', 'path' => $log, 'level' => 'debug'],
        'paystack.throw' => true,
    ]);

    Http::fake(['api.paystack.co/balance' => Http::response(['status' => false, 'message' => 'Bad key ' . LEAKY_KEY], 401)]);
    try {
        Paystack::using(LEAKY_KEY)->balance()->fetch();
    } catch (PaystackException $e) {
        report($e);
    }

    Http::fake(fn (Request $request) => throw new ConnectException('timed out', $request->toPsrRequest()));
    try {
        Paystack::using(LEAKY_KEY)->transactions()->verify('ref');
    } catch (PaystackException $e) {
        report($e);
    }

    $written = file_get_contents($log);

    expect($written)->toContain('AuthenticationException(code: 401): Bad key [redacted]')
        ->and($written)->toContain('ConnectionException')
        ->and($written)->not->toContain(LEAKY_KEY)
        ->and($written)->not->toContain('mustNeverLeak');

    @unlink($log);
});
