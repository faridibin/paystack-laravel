<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Http;

use Closure;
use Faridibin\Paystack\Contracts\ClientInterface;
use Faridibin\Paystack\Exceptions\{ApiException, ConnectionException, PaystackException};
use Faridibin\Paystack\Support\{ClientOptions, PublicEndpoints, QueryString, Redactor, RetryPolicy};
use Illuminate\Http\Client\{ConnectionException as LaravelConnectionException, Factory, PendingRequest, RequestException};
use LogicException;
use Throwable;

/**
 * Sends Paystack requests through Laravel's HTTP client.
 *
 * Because every request goes through the container's `Http` factory, apps can
 * use Http::fake(), Http::assertSent() and Http::preventStrayRequests() in their
 * tests, and any global HTTP middleware they register applies too.
 *
 * Each call builds a fresh PendingRequest, so clients for different secret keys
 * never share request state, in a web request, a queued job or a long-running
 * worker.
 */
final class PaystackHttpClient implements ClientInterface
{
    /**
     * The secret key, or null for a keyless client.
     */
    private readonly ?string $secretKey;

    /**
     * @param Closure(): Factory $http Resolves Laravel's HTTP factory at send time, so fakes
     *                                 registered after the client was built still apply.
     * @param string|null $secretKey Secret key, or null for a keyless client.
     * @param ClientOptions $options Transport options.
     */
    public function __construct(
        private readonly Closure $http,
        #[\SensitiveParameter] ?string $secretKey,
        private readonly ClientOptions $options = new ClientOptions(),
    ) {
        $this->secretKey = $secretKey === null || trim($secretKey) === '' ? null : trim($secretKey);
    }

    /**
     * Get the secret key, or null for a keyless client.
     *
     * @return string|null
     */
    public function getSecretKey(): ?string
    {
        return $this->secretKey;
    }

    /**
     * Get the transport options in use.
     *
     * @return ClientOptions
     */
    public function getOptions(): ClientOptions
    {
        return $this->options;
    }

    /**
     * Send a request to the Paystack API.
     *
     * A connection failure becomes a new ConnectionException rather than wrapping
     * Laravel's, because Laravel's exception chains Guzzle's, which holds the
     * Authorization header.
     *
     * @param string $method The HTTP method (e.g. GET, POST)
     * @param string $endpoint The API path, relative to the base URL
     * @param array $options Request options passed to Laravel's PendingRequest::send()
     * @return array|PaystackException The decoded body, or the typed exception when the
     *                                 request failed and the `throw` option is off.
     *
     * @throws \Faridibin\Paystack\Exceptions\MissingSecretKeyException
     * @throws PaystackException When the request failed and the `throw` option is on.
     */
    public function send(string $method, string $endpoint, array $options = []): mixed
    {
        PublicEndpoints::guard($method, $endpoint, $this->secretKey);

        $method = strtoupper($method);

        try {
            $response = $this->request($method)->send($method, $endpoint, QueryString::withBooleans($options));
        } catch (LaravelConnectionException $e) {
            return $this->fail(
                (new ConnectionException('Could not connect to Paystack: ' . self::withoutQueryStrings($e->getMessage())))
                    ->withRequest($method, $endpoint)
            );
        }

        $status = $response->status();
        $body = $response->json();

        if ($status >= 400) {
            return $this->fail(ApiException::fromResponse($status, $body)->withRequest($method, $endpoint));
        }

        if (!\is_array($body)) {
            return $this->fail(
                (new ApiException("Paystack returned a response that is not valid JSON (HTTP {$status}).", $status))
                    ->withRequest($method, $endpoint)
            );
        }

        return $body;
    }

    /**
     * Build a fresh request for one call.
     *
     * @param string $method The HTTP method, used to decide whether a failed call is retried
     * @return PendingRequest
     * @internal Public so tests can inspect the transport options.
     */
    public function request(string $method): PendingRequest
    {
        $request = ($this->http)()
            ->baseUrl($this->options->baseUrl)
            ->acceptJson()
            ->asJson()
            ->timeout($this->options->timeout)
            ->connectTimeout($this->options->connectTimeout);

        if ($this->secretKey !== null) {
            $request->withToken($this->secretKey);
        }

        if ($this->options->retries > 0) {
            $request->retry(
                $this->options->retries + 1,
                fn (int $attempt): int => RetryPolicy::delay($attempt, $this->options->retryDelay),
                fn (Throwable $e): bool => RetryPolicy::shouldRetry(
                    $method,
                    $e instanceof RequestException ? $e->response->status() : null,
                    $e instanceof LaravelConnectionException,
                ),
                throw: false,
            );
        }

        return $request;
    }

    /**
     * Keep the secret key out of var_dump(), dd() and print_r().
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'secretKey' => $this->secretKey === null ? null : Redactor::MASK,
            'options' => $this->options,
        ];
    }

    /**
     * A client must never be serialized: the payload would contain the secret key.
     *
     * @return array
     * @throws LogicException
     */
    public function __serialize(): array
    {
        throw new LogicException(
            "A Paystack client cannot be serialized because it holds a secret key. Store an identifier instead (e.g. a workspace id) and call Paystack::using() where it is used."
        );
    }

    /**
     * Return or throw the exception, depending on the `throw` option.
     *
     * @param PaystackException $exception The exception describing the failed request
     * @return PaystackException
     */
    private function fail(PaystackException $exception): PaystackException
    {
        if ($this->options->throw) {
            throw $exception;
        }

        return $exception;
    }

    /**
     * Drop query strings from URLs in transport error messages; they can hold
     * account numbers and other customer data.
     *
     * @param string $message The transport error message
     * @return string
     */
    private static function withoutQueryStrings(string $message): string
    {
        return (string) preg_replace('#(https?://[^\s?]+)\?\S*#', '$1', $message);
    }
}
