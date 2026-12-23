# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [1.3.1] - 2026-12-23

### Added
- README section and tests for the subscription schedule fields: `billing_day` on products; `first_charge_date`, `first_payment_amount` and `prorate_first_payment` on payments. The client sends them as given, so earlier versions can use them too.

## [1.3.0] - 2026-12-18

### Added
- Typed API errors: `ValidationException` (400, 422), `ApiAuthenticationException` (401, 403), `PaymentException` (402), `NotFoundException` (404), `ConflictException` (409) and `RateLimitException` (429, with `getRetryAfter()`). All of them extend `ApiErrorException`, so existing `catch` blocks keep working.
- `NetworkException::isRequestSent()` and `isTimeout()`. When `isRequestSent()` is true, a payment or refund may have been processed although no answer arrived.
- `ErrorCode` constants and `StatusConstants::COMMISSION_BY_*`.
- `examples/` directory.

### Changed
- Timeout, retry and SSL options belong to the client they were given to. Creating a second client no longer changes the first one, and `setConfig()` applies to services already in use. The `Tahsilat::set*()` methods keep working as defaults for clients that do not set the option themselves; because creating a client no longer resets them, a value set before the client is created now applies too.
- Read requests are also repeated when the connection breaks. Payments, refunds and other writes are repeated only when the connection could not be established.
- Transaction, subscription, customer and product IDs must be numeric; anything else throws `InvalidRequestException` before a request is sent.
- An `expires_at` outside the 10-minute token lifetime is ignored.
- `Tahsilat::VERSION` follows the released version again.

### Fixed
- cURL could silently resend a payment when a reused connection had been closed; writes now always open a new connection.

### Security
- `var_dump()` and `print_r()` of a client no longer show the secret key or the access token.
- The raw response body is no longer part of the error message when the API answers with invalid JSON.
- Responses larger than 10 MB are rejected.

## [1.2.11] and earlier 1.2 releases

### Added
- Product categories: `products->create()` accepts `category_id` (the API assigns the default category when it is omitted), `Product` exposes `category_id` and `category_name`, and `products->listCategories()` calls `GET products/categories` and returns the groups as `ProductCategoryGroup[]`.
- Product management: `products->retrieve()`, `update()`, `updateMetadata()`, `search()` and `delete()`.
- Customer management: `customers->retrieve()`, `update()`, `search()` and `delete()`. Searches return a `ProductSearchResult` / `CustomerSearchResult` with `meta` and the list of resources.
- Subscription cancellation: `subscriptions->cancel($subscriptionId)` calls `POST subscriptions/{id}/cancel` and returns a `SubscriptionCancellation` (`subscription_id`, `status`, `status_text`, `cancelled_at`, `isCancelled()`). The call is idempotent: an already cancelled subscription answers with the date of the first cancellation. Requires a secret key.
- Subscription (recurring payment) support, matching the API docs: `products->create()` accepts `is_recurring`, `billing_interval`, `interval_count`; `payments->create()` accepts `subscription_credential_id`. `Product` gains `isRecurring()` / `getRecurringText()`.
- `TransactionResult` and `WebhookEvent` expose the new `subscription` block via `hasSubscription()`, `getSubscription()`, `getSubscriptionId()`, `getSubscriptionCycleNumber()`, `isInitialSubscriptionPayment()` and `getSubscriptionStatusTextTr()`.
- `StatusConstants::SUBSCRIPTION_STATUS_*` and `StatusConstants::BILLING_INTERVAL_*` constants.
- `TransactionResult` exposes the new `customer` block (customer fields plus the customer's own metadata) via `hasCustomer()`, `getCustomer()`, `getCustomerId()`, `getCustomerMetadataValue()` and `getCustomerMetadataAsKeyValue()`. The block is `null` when the transaction has no customer; webhook payloads do not carry it.
- `Commission` resource now exposes the card-scope dimensions that make each rate row unambiguous under POS Switch: `card_type`, `is_on_us`, `is_foreign`, plus an `isForeign()` helper. Duplicate rate values can be told apart by `installment` + these fields.
- Commission listing now covers **all** of the merchant's active POSes (not just the primary one). Each row carries `company_pos_credential_id`, `pos_id` and `pos_name`, so rates stay attributable per POS. `getBankName()` now resolves from `pos_name`.

### Changed
- An access token rejected with HTTP 403 and error code 1002 is now refreshed and the request retried once, like a 401.
- `commissions->search()` without a BIN previously returned only the primary POS's rates; it now returns every active POS's rates. Existing fields are unchanged (additive).

### Fixed
- A request could carry the body of the previous request made by the same service, e.g. `transactions->retrieve()` after `transactions->refund()`.
- `init.php` did not load the subscription classes, so `$tahsilat->subscriptions` failed without Composer.

## [2.0.0] - 2026-01-XX

### Breaking Changes
- **Minimum PHP version updated to 7.4.0** - PHP 5.x, 7.0, 7.1, 7.2 and 7.3 are no longer supported
- Type declarations added to method signatures
- Typed properties used throughout the codebase

### Security Improvements
- Timing-safe comparison (hash_equals) used for webhook signature verification
- HTTP header injection protection added (CR/LF characters are sanitized)
- SSRF protection: HTTP redirects are disabled
- OpenSSL extension is now required

### New Features
- Full support for PHP 7.4, 8.0, 8.1, 8.2, 8.3, 8.4 and 8.5
- PHP 8.2+ compatibility with `#[\AllowDynamicProperties]` attribute
- `Tahsilat::reset()` method added for testing environments
- `parseSignatureHeader()` method added to Webhook class

### Improvements
- cURL handle check uses `CurlHandle` class for PHP 8.0+
- Better error messages and exception handling
- PHPStan level 6 compatibility
- `JSON_THROW_ON_ERROR` used in JSON operations
- `PHP_QUERY_RFC3986` encoding for query strings

### Fixes
- `curl_close()` deprecation issue fixed for PHP 8.0+
- Null safety improvements

## [1.1.6] - Previous Version

- PHP 5.6+ support (no longer supported)
- Initial stable release