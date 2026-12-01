<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel;

use Faridibin\Paystack\Paystack as PaystackSDK;
use Faridibin\Paystack\Support\ClientOptions;
use Faridibin\PaystackLaravel\Http\PaystackHttpClient;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * Builds fully registered Paystack clients for any secret key.
 *
 *     app(PaystackFactory::class)->make($workspace->paystack_secret_key)
 *
 * Every call returns a new SDK instance with its own HTTP client and service
 * instances. Nothing is cached or shared, so one workspace's key can never be
 * used for another workspace's call, and the default `paystack` singleton (the
 * app's own key) is never touched. That holds in queued jobs and long-running
 * workers (Octane, Horizon) as well as in web requests.
 *
 * Transport options (base_url, timeout, connect_timeout, retries, retry_delay,
 * throw) and the enabled services are read from config('paystack') on each call.
 */
final class PaystackFactory
{
    /**
     * Constructor for the PaystackFactory.
     *
     * @param Container $container
     */
    public function __construct(
        private readonly Container $container
    )
    {
        //
    }

    /**
     * A client for the given secret key. Null (or blank) builds a keyless client
     * that can only call Paystack's public endpoints.
     *
     * @param string|null $secretKey The Paystack secret key; null for a keyless client
     * @return PaystackSDK
     */
    public function make(#[\SensitiveParameter] ?string $secretKey = null): PaystackSDK
    {
        $client = new PaystackHttpClient(
            fn (): HttpFactory => $this->container->make(HttpFactory::class),
            $secretKey,
            ClientOptions::fromArray((array) $this->container->make('config')->get('paystack', [])),
        );

        return (new PaystackSDK(client: $client))
            ->registerServices(PaystackServices::getEnabledServices());
    }

    /**
     * A client for the app's own key, config('paystack.secret_key').
     *
     * This is what the `paystack` singleton and the Paystack facade use.
     *
     * @return PaystackSDK
     */
    public function default(): PaystackSDK
    {
        return $this->make($this->container->make('config')->get('paystack.secret_key'));
    }

    /**
     * A client with no secret key, for Paystack's public endpoints
     * (GET /bank, /country, /address_verification/states, /decision/bin/{bin}).
     *
     * @return PaystackSDK
     */
    public function keyless(): PaystackSDK
    {
        return $this->make(null);
    }
}
