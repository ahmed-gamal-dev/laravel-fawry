# Build report

Built at `/Users/ahmedgamal/Server/opensource/laravel-fawry` after the user confirmed this active-workspace path. The initially named `/home/ahmedgamal/opensource/laravel-fawry` path was absent. The requested sibling `laravel-zatca` and `laravel-paymob` packages were also absent; the available `laravel-paypal` package was read in full for conventions. Its existing `README.md` modification was left untouched.

## File map

| Path | Responsibility |
| --- | --- |
| `composer.json`, `.env.example`, `.gitignore`, `phpunit.xml` | Package metadata, empty environment placeholders, local exclusions and PHPUnit setup. |
| `config/fawry.php` | Environment-backed settings with sandbox defaults. |
| `src/FawryServiceProvider.php` | Config merge/publishing and singleton bindings. |
| `src/FawryConfig.php` | Required-value, environment, HTTPS-origin, currency, language and timeout validation. |
| `src/Fawry.php`, `src/FawryClient.php` | Aggregate API, HTTP calls, error mapping and explicit verified-notification event dispatch. |
| `src/Signature/Signature.php` | Plain SHA-256 request/notification builders and strict constant-time verification. |
| `src/Data/` | Integer-minor-unit money, charge/refund/cancel/card-token/status DTOs and verified notification DTO. |
| `src/Enums/` | Payment method, order status, environment and language. |
| `src/Notifications/` | Raw form/JSON body parsing and fail-closed Notification v2 verification. |
| `src/Events/` | Paid, failed, expired, refunded and verified notification events. |
| `src/Exceptions/` | Configuration, signature, response and provider API exceptions. |
| `tests/` | Independent fixed signature vectors, request wire checks, notification verification, config and error cases, and stray-request guard. |
| `.github/workflows/tests.yml` | PHP 8.2/Laravel 11/Testbench 9, PHP 8.3/Laravel 12/Testbench 10 and PHP 8.4/Laravel 13/Testbench 11 matrix. |
| `README.md`, `LICENSE`, `CHANGELOG.md` | Complete Arabic-first and English package documents, MIT license and release history. |

## API facts verified from sources

| Fact | Source and conclusion |
| --- | --- |
| Sandbox and production origins; charge path and fields | APIs.io Payments OpenAPI publishes both HTTPS origins, `POST /ECommerceWeb/Fawry/payments/charge`, `PayAtFawry`, `CARD`, `MWALLET`, `VALU`, `CASH_ON_DELIVERY`, and the charge signature description. |
| Charge signature ordering | The published OpenAPI description is `merchantCode + merchantRefNum + customerProfileId + paymentMethod + amount(2dp) + secureKey`. The implementation follows it. |
| Status inquiry and signature | APIs.io Orders OpenAPI lists `GET /ECommerceWeb/Fawry/payments/status/v2` with `merchantCode`, `merchantRefNumber`, `signature`, in that signature order before the key. |
| Refund signature | APIs.io Refunds OpenAPI documents `merchantCode + referenceNumber + refundAmount(2dp) + reason + secureKey`. Missing reason is sent/signed as an empty string. |
| Unpaid cancellation signature | APIs.io Orders OpenAPI documents `orderRefNo + merchantAccount + lang + secureKey`. |
| Token list/delete paths | The Postman collection and two public PHP SDKs use `GET`/`DELETE /ECommerceWeb/Fawry/cards/cardToken`; the list signature uses merchant code/profile ID/key and deletion adds the token before the key. |
| Notification v2 | Fawry's official pages were attempted but failed DNS/connection retrieval. The independent Fawry Node SDK and a secondary validator guide corroborate plain SHA-256 and the seven-field notification order. The payload key `merchantRefNumber` and the misspelled optional `paymentRefrenceNumber` are implemented; older SDKs differ on the merchant-ref alias. |

## Secondary or unconfirmed details

- The saved-token charge signature is **unconfirmed**: the current published OpenAPI recipe omits `cardToken`, while older public SDKs include it after amount. This implementation follows the published OpenAPI recipe and omits the token from the signature, but still includes the token as a request field. Confirm with merchant documentation before using saved-token charges.
- The Postman collection uses the `cardToken` list path; some descriptions call the response field `customerTokenList`. No authoritative source retrieved here confirmed a distinct `/customerTokenList` path. The implementation uses `/cardToken` and accepts that response property.
- The official Notification v2 portal could not be fetched. Its exact payload aliases and notification signature need merchant-account confirmation. The verifier accepts both `merchantRefNumber` and the older `merchantRefNum`; `paymentRefrenceNumber` is optional and empty in the signature when absent.
- The official portal did not confirm the provider error-code examples `9901` and `9919`; the client rejects any HTTP-200 response whose `statusCode` is not 200, and the tests include both sample codes.
- Postman examples show `PAYATFAWRY`, while the published Payments OpenAPI enum says `PayAtFawry`; the implementation follows the OpenAPI enum.
- The catalog OpenAPI describes cancellation/refund response structures incompletely. The client expects `statusCode` and `statusDescription`; these response details need merchant verification.
- No live merchant account was used, and no claim of live testing is made.

## Deliberately left out

- No card-data collection, token creation, hosted checkout UI, 3-D Secure/browser flow or raw card processing. The documented token-creation flow requires payment-card details; accepting them on a merchant server would pull the host application into PCI scope. A saved token can be charged, listed and deleted.
- No migrations, models, routes, controllers, views, jobs or persistence. The host application owns order state, authorization, idempotency/deduplication and fulfillment.
- No automatic retries for mutating API calls and no live-merchant tests.
- No Fawry affiliation, endorsement, partnership or PCI-compliance claim.

## Validation commands and results

The local PHP interpreter was 8.4.22; no system PHP configuration was changed.

- `php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer validate --strict --no-interaction` — passed; Composer warned that the local root version defaults to `1.0.0`.
- `php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer install --no-interaction --no-progress` — did not complete: parallel archive writes returned cURL error 23.
- `php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer install --prefer-source --no-interaction --no-progress` — failed because Composer's existing global bare Git cache was not trusted by Git.
- `GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.bareRepository GIT_CONFIG_VALUE_0=all php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer install --prefer-source --no-interaction --no-progress` — stopped after the source clone made no progress.
- `COMPOSER_MAX_PARALLEL_HTTP=1 COMPOSER_MAX_PARALLEL_PROCESSES=1 php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer install --prefer-dist --no-interaction --no-progress` — failed during archive extraction on the active mounted workspace with `Device not configured` and `The provided cwd "" does not exist`. Hiding system `unzip` to use PHP ZipArchive did not resolve the mount errors.
- `PATH="/Users/ahmedgamal/Server/opensource/laravel-paypal/vendor/bin:/Users/ahmedgamal/Library/Application Support/Herd/bin:/usr/bin:/bin" php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer test` — passed: 22 tests, 74 assertions, using PHP 8.4.22, Laravel 12.77, Testbench 10.14 and PHPUnit 11.5.58 from the read-only sibling dependency installation. A temporary package-local autoloader bridge was removed after the run; the sibling package was not modified.
- `PATH="/Users/ahmedgamal/Server/opensource/laravel-paypal/vendor/bin:/Users/ahmedgamal/Library/Application Support/Herd/bin:/usr/bin:/bin" php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer format:check` — passed with Pint 1.30.4.
- `php /Users/ahmedgamal/Server/opensource/laravel-paypal/vendor/bin/pint src tests config` — applied formatting; the subsequent Pint check passed.

The tests and formatter ran against the available Laravel 12/Testbench 10 sibling dependency set because Composer could not finish installing this package's dependencies on the active mounted workspace. The PHP 8.2/11 and PHP 8.4/13 CI matrix has not run locally.

## TODOs

- Confirm saved-token signature and notification parameter names against current merchant documentation.
- Confirm token-list route and cancel/token response shapes in the target merchant environment.

## Untested

- Live or sandbox credentials, actual money movement, network/TLS interoperability and merchant-specific permissions.
- Laravel 11/12/13 CI matrix execution on GitHub Actions.
- Provider behavior for all payment methods, token operations and HTTP 200 business-error codes.

## What needs a merchant account

1. Confirm the saved-token charge signature and token-list route against the current merchant integration guide.
2. Verify a sandbox PayAtFawry charge, status inquiry, refund and unpaid cancellation with the account's credentials.
3. Send authentic Notification v2 deliveries and confirm raw form/JSON field names, signature, status mapping and deduplication policy.
4. Confirm token operations, response shapes and merchant permissions without sending raw payment-card data through the package.
