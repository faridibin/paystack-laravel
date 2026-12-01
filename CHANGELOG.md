# Changelog

All notable changes to `faridibin/paystack-laravel` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html). Before 1.0, a minor version (0.3 to 0.4) may contain breaking changes; they are marked **Breaking**.

The README's "Upgrading from" sections explain how to move between versions. Changes to the Paystack client itself are in [faridibin/paystack-php's changelog](https://github.com/faridibin/paystack-php/blob/main/CHANGELOG.md).

## [0.4.0] - 2026-12-01

### Added

- A `webhooks` config block:
  - `ips` (`PAYSTACK_WEBHOOK_IPS`): the IPs webhooks are accepted from, as an array or a comma-separated string. Defaults to the IPs in Paystack's docs.
  - `account_parameter`: the route parameter that names the account, so a route such as `/webhooks/paystack/{tenant}` reaches the `WebhookSecretResolver`. `{account}` keeps working on the package's own route.
  - `failure_status` (`PAYSTACK_WEBHOOK_FAILURE_STATUS`, default 403): the status for a rejected webhook. Below 400 the response is empty, so Paystack stops retrying.
- `WebhookVerifier` and `Paystack::verifyWebhook($request, $secretKey)`, which return `true` or `false` without throwing, so an app's own route can decide the response.

### Changed

- **Breaking:** routes are off by default. `routes.enabled` reads `PAYSTACK_ROUTES_ENABLED`, default `false`. Set it to `true`, or Paystack's webhooks to `/paystack/webhook` get a 404.
- **Breaking:** `GET /paystack/transaction/{id}` is registered only when `routes.transaction` (`PAYSTACK_TRANSACTION_ROUTE`) is also on. A published config without that key keeps it off.
- **Breaking:** requires `faridibin/paystack-php` ^0.5, which writes dates in `toArray()` as ISO 8601 with their offset.
- The webhook middleware checks the caller's IP before the signature on every route, not only on account routes. A request that fails both is rejected as "IP not whitelisted" instead of "Invalid signature", with the same status.
- `ValidateWebhookSignature`'s constructor takes a `WebhookVerifier` instead of the container. This only matters if you construct it yourself.
- Bool query parameters go out as `true` and `false` through Laravel's HTTP client, as Paystack's docs show them.

### Security

- The transaction route fetched any transaction on the app's Paystack account, with the app's secret key, for whoever opened the URL. Paystack's transaction ids are sequential, so customers' emails, amounts and card details could be read by counting through them. It is now off unless turned on, and the README says to put it behind middleware that checks the user may see that transaction.

## [0.3.1] - 2026-11-30

### Changed

- **Breaking:** the default `paystack.currency` is GHS (it was NGN). The package never sends it, but an app that reads `config('paystack.currency')` without setting `PAYSTACK_CURRENCY` now gets GHS. Set `PAYSTACK_CURRENCY=NGN` to keep NGN.

## [0.3.0] - 2026-11-30

### Added

- Laravel 13 support.
- `POST /paystack/webhook/{account}` for webhooks from workspaces' own Paystack accounts, checked against the key from a `WebhookSecretResolver`. Register one with `Paystack::resolveWebhookSecretUsing()`. Until then the route rejects everything.
- `Paystack::using($secretKey)` for a client with another account's key, and `Paystack::keyless()` for public endpoints.
- Config keys `base_url`, `timeout`, `connect_timeout`, `retries`, `retry_delay` and `throw`.
- `BankTransferRejectedEvent` for `bank.transfer.rejected`.
- An optional `account` property on webhook events (null on the default route), and `eventName`, the name Paystack sent, on `WebhookReceived` and `WebhookHandled`.

### Changed

- **Breaking:** requires `faridibin/paystack-php` ^0.4, which changes how errors are typed.
- **Breaking:** `WebhookReceived::$event` and `WebhookHandled::$event` are nullable.
- **Breaking:** a controller that extends the package's and defines `onBankTransferRejected()` must use the signature `onBankTransferRejected(array $payload): Response`.
- Requests go through Laravel's HTTP client, so `Http::fake()`, `Http::preventStrayRequests()` and global HTTP middleware apply to Paystack calls.
- Requests time out after 30s (10s to connect) instead of waiting forever. Set `PAYSTACK_TIMEOUT=0` to restore the old behaviour.
- An empty `PAYSTACK_SECRET_KEY` is no longer an error when the facade is resolved. Public endpoints work, and anything else throws `MissingSecretKeyException`.
- A webhook event the package doesn't know gets a 200 instead of a 422, so Paystack stops retrying it. `WebhookReceived` fires for it with `event` set to `null`. A webhook with no `event` field still gets a 422.

### Fixed

- `bank.transfer.rejected` webhooks were rejected with a 422, so Paystack kept retrying them.

## [0.2.0] - 2026-06-16

### Added

- Tests for the services and webhook handling, and CI and release workflows.
- Docblocks for every webhook event, and a full README.

### Changed

- **Breaking:** requires PHP 8.2 or newer, Laravel 11 or 12, and `faridibin/paystack-php` ^0.3.
- The default `paystack.currency` is the string `'NGN'` instead of the `Currency::NGN` enum case.

## [0.1.20] - 2025-11-02

### Changed

- The lock file uses `faridibin/paystack-php` v0.2.7. The package's requirements are unchanged.

## [0.1.19] - 2025-11-02

### Changed

- The lock file uses `faridibin/paystack-php` v0.2.6. The package's requirements are unchanged.

## [0.1.18] - 2025-11-02

### Changed

- Updated the lock file. The package's requirements are unchanged.

## [0.1.17] - 2025-06-21

### Changed

- `illuminate/support` accepts any version (it was ^11.34).

## [0.1.16] - 2025-04-10

### Changed

- Updated the lock file. The package's requirements are unchanged.

## [0.1.15] - 2025-01-15

### Added

- An event class for each Paystack webhook event (e.g. `ChargeSuccessEvent`, `TransferFailedEvent`), dispatched by the `HandlesWebhookEvents` trait.

### Changed

- `WebhookController` uses the `WebhookEvent` enum, and `WebhookReceived` and `WebhookHandled` carry the event type and data.

## [0.1.14] - 2025-01-14

### Changed

- The lock file uses `faridibin/paystack-php` v0.2.1. The package's requirements are unchanged.

## [0.1.2] - 2025-01-14

Tagged after 0.1.12 and 0.1.13 but numbered lower, so Composer sorts it before them.

### Added

- `POST /paystack/webhook`, with the `ValidateWebhookSignature` middleware, `WebhookController` and `WebhookRequest`.
- `GET /paystack/transaction/{id}`, with `TransactionController` and a view.
- `WebhookReceived` and `WebhookHandled` events.
- Config to turn the routes on or off and set their middleware.

## [0.1.13] - 2024-12-15

### Removed

- The `paystack-migrations` publish tag. The package has no migrations.

## [0.1.12] - 2024-12-12

### Fixed

- `PaystackServices` reported every service as enabled, even one turned off in config, and passed `enableService()` its arguments in the wrong order.

## [0.1.1] - 2024-12-12

### Added

- Enabling and disabling individual services.

## [0.1.0] - 2024-12-09

### Added

- First release: the service provider, the `Paystack` facade, `PaystackServices`, and a publishable config file.

[0.4.0]: https://github.com/faridibin/paystack-laravel/compare/v0.3.1...v0.4.0
[0.3.1]: https://github.com/faridibin/paystack-laravel/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/faridibin/paystack-laravel/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/faridibin/paystack-laravel/compare/v0.1.20...v0.2.0
[0.1.20]: https://github.com/faridibin/paystack-laravel/compare/v0.1.19...v0.1.20
[0.1.19]: https://github.com/faridibin/paystack-laravel/compare/v0.1.18...v0.1.19
[0.1.18]: https://github.com/faridibin/paystack-laravel/compare/v0.1.17...v0.1.18
[0.1.17]: https://github.com/faridibin/paystack-laravel/compare/v0.1.16...v0.1.17
[0.1.16]: https://github.com/faridibin/paystack-laravel/compare/v0.1.15...v0.1.16
[0.1.15]: https://github.com/faridibin/paystack-laravel/compare/v0.1.14...v0.1.15
[0.1.14]: https://github.com/faridibin/paystack-laravel/compare/v0.1.2...v0.1.14
[0.1.2]: https://github.com/faridibin/paystack-laravel/compare/v0.1.13...v0.1.2
[0.1.13]: https://github.com/faridibin/paystack-laravel/compare/v0.1.12...v0.1.13
[0.1.12]: https://github.com/faridibin/paystack-laravel/compare/v0.1.1...v0.1.12
[0.1.1]: https://github.com/faridibin/paystack-laravel/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/faridibin/paystack-laravel/releases/tag/v0.1.0
