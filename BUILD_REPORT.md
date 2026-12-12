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
| Sandbox and production origins; charge path and fields | [APIs.io Payments OpenAPI](https://apis.io/apis/fawry/fawry-payments-api/) publishes both HTTPS origins, `POST /ECommerceWeb/Fawry/payments/charge`, `PayAtFawry`, `CARD`, `MWALLET`, `VALU`, `CASH_ON_DELIVERY`, and the generic charge signature description. |
| Non-card charge signature ordering | The published OpenAPI description is `merchantCode + merchantRefNum + customerProfileId + paymentMethod + amount(2dp) + secureKey`. PayAtFawry keeps this recipe unchanged. |
| Direct saved-card and 3DS signatures | Fawry's direct-card and 3DS Guzzle examples mirrored in [Context7](https://context7.com/websites/developer_fawrystaging/llms.txt) include `cardToken + cvv` after the two-decimal amount; 3DS adds `returnUrl` after CVV and sends `enable3DS=true`. The package implements these as separate explicit flows. |
| Status inquiry and signature | [APIs.io Orders OpenAPI](https://apis.io/apis/fawry/fawry-orders-api/) lists `GET /ECommerceWeb/Fawry/payments/status/v2` with `merchantCode`, `merchantRefNumber`, `signature`, in that signature order before the key. |
| Refund signature | [APIs.io Refunds OpenAPI](https://apis.io/apis/fawry/fawry-refunds-api/) documents `merchantCode + referenceNumber + refundAmount(2dp) + reason + secureKey`. Missing reason is sent/signed as an empty string. |
| Unpaid cancellation signature | [APIs.io Orders OpenAPI](https://apis.io/apis/fawry/fawry-orders-api/) documents `orderRefNo + merchantAccount + lang + secureKey`. Competing public orders differ; compare [Gulf Payments](https://github.com/ziadadel001/laravel_Gulf_payments/blob/4dbe42a01f8fed79e38b31bf7cb50023dc47d98d/src/Gateways/Fawry/FawryGateway.php#L677-L692) and [Sarraf](https://github.com/muhammedalaa1/sarraf/blob/9e4bc8f3ac72c44eb51ce813ba70f8f9eca8d142/packages/fawry/src/signature.ts#L70-L76). |
| Token list/delete paths | The [Postman collection](https://documenter.getpostman.com/view/18669092/2s935uG13d) and two public PHP SDKs use `GET`/`DELETE /ECommerceWeb/Fawry/cards/cardToken`; the list signature uses merchant code/profile ID/key and deletion adds the token before the key. |
| Notification v2 | [Fawry Server Notification v2](https://developer.fawrystaging.com/docs/sdks/payment-notifications/server-notification-v2) documents `fawryRefNumber + merchantRefNumber + paymentAmount(2dp) + orderAmount(2dp) + orderStatus + paymentMethod + paymentRefrenceNumber-or-empty + secureKey`. The documented `PAYATFAWRY` spelling is mapped only after validating the exact original signed values. The official page could not be retrieved from this build environment; independent [Cofa12 validator](https://github.com/Cofa12/Payment-validator/blob/e779d4d7779e8a829ba7b70982c0d78d7555ea42/src/Gateways/Fawry/FawryNotificationValidator.php#L14-L111) and [Fawry Node SDK](https://github.com/fawry-api/fawry-node/blob/master/index.js) sources corroborate the plain SHA-256 recipe. |

## Secondary or unconfirmed details

- Older public clients differ on saved-token signature fields, including token-only variants that omit CVV. The implementation follows Fawry's direct-card Guzzle examples mirrored in Context7: token and CVV are both signed and sent; token-only calls are rejected before transport. No merchant request was validated.
- The alternate direct-card wire reference spelling (`merchantRefNum` versus `merchantRefNumber`), real 3DS response variants and merchant acceptance of direct CARD/3DS still require staging confirmation. The package keeps its existing `merchantRefNum` wire field and does not send both names or fall back.
- The Postman collection uses the `cardToken` list path; some descriptions call the response field `customerTokenList`. No authoritative source retrieved here confirmed a distinct `/customerTokenList` path. The implementation uses `/cardToken` and accepts that response property.
- The official Notification v2 portal could not be fetched from this build environment. The verifier accepts `merchantRefNumber` and the existing checked `merchantRefNum` alias; `paymentRefrenceNumber` is optional and contributes empty only when absent. Actual merchant callback aliases still need confirmation.
- The official portal did not confirm the provider error-code examples `9901` and `9919`; the client rejects any HTTP-200 response whose `statusCode` is not 200, and the tests include both sample codes.
- Postman examples use `PAYATFAWRY`, while other public sources use `PayAtFawry`. Both exact spellings are supported only after the original text has passed signature verification; case changes with a reused digest fail.
- The catalog OpenAPI describes cancellation/refund response structures incompletely. The client expects `statusCode` and `statusDescription`; these response details need merchant verification.
- No live merchant account was used, and no claim of live testing is made.

## Deliberately left out

- No card-number/expiry/CVV collection or token creation, hosted checkout UI or browser-based 3DS orchestration. Accepting card data on a merchant server would pull the host application into PCI scope. Direct token CARD and explicit 3DS request flows are implemented; the host application owns any redirect/action handling.
- No migrations, models, routes, controllers, views, jobs or persistence. The host application owns order state, authorization, idempotency/deduplication and fulfillment.
- No automatic retries for mutating API calls and no live-merchant tests.
- No Fawry affiliation, endorsement, partnership or PCI-compliance claim.

## Validation commands and results

The branch started from commit `7dd2a8b8c9d3fc59a3266a8bb7cc58666965edfb`. The baseline was PHP 8.4.22, Laravel 12.77.0, Testbench 10.14.0 and PHPUnit 11.5.58: 22 tests and 74 assertions passed. The two requested defects were reproduced by regression tests before the source fixes: uppercase `PAYATFAWRY` did not verify, and the direct-card API had no CVV-aware signature/request path. No system PHP configuration was changed.

- `php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer validate --strict --no-interaction` — passed; Composer warned that the local root version defaults to `1.0.0`.
- `php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer install --no-interaction --no-progress` — did not complete: parallel archive writes returned cURL error 23.
- `php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer install --prefer-source --no-interaction --no-progress` — failed because Composer's existing global bare Git cache was not trusted by Git.
- `GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.bareRepository GIT_CONFIG_VALUE_0=all php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer install --prefer-source --no-interaction --no-progress` — stopped after the source clone made no progress.
- `COMPOSER_MAX_PARALLEL_HTTP=1 COMPOSER_MAX_PARALLEL_PROCESSES=1 php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer install --prefer-dist --no-interaction --no-progress` — failed during archive extraction on the active mounted workspace with `Device not configured` and `The provided cwd "" does not exist`. Hiding system `unzip` to use PHP ZipArchive did not resolve the mount errors.
- `PATH="/Users/ahmedgamal/Server/opensource/laravel-paypal/vendor/bin:/Users/ahmedgamal/Library/Application Support/Herd/bin:/usr/bin:/bin" php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer test` — passed: 22 tests, 74 assertions, using PHP 8.4.22, Laravel 12.77, Testbench 10.14 and PHPUnit 11.5.58 from the read-only sibling dependency installation. A temporary package-local autoloader bridge was removed after the run; the sibling package was not modified.
- `PATH="/Users/ahmedgamal/Server/opensource/laravel-paypal/vendor/bin:/Users/ahmedgamal/Library/Application Support/Herd/bin:/usr/bin:/bin" php /Users/ahmedgamal/Library/Application\ Support/Herd/bin/composer format:check` — passed with Pint 1.30.4.
- `php /Users/ahmedgamal/Server/opensource/laravel-paypal/vendor/bin/pint src tests config` — applied formatting; the subsequent Pint check passed.

During the card-signing and notification fix, Composer archive extraction from the active checkout failed with a working-directory error. Fresh dependency resolutions and test runs were therefore performed from an isolated temporary copy of the current source, with vendor directories under `/tmp`; no generated dependency files are tracked.

| Matrix cell | Runtime versions resolved | Result |
| --- | --- | --- |
| PHP 8.2.31 / Laravel 11.57.2 / Testbench 9.20.0 / PHPUnit 11.5.58 | Composer update used `--no-security-blocking` because the default advisory policy blocks every available Laravel 11 version. Composer still reported 36 advisories affecting 2 packages. | 31 tests, 102 assertions passed. This was an isolated compatibility test only, not a production dependency recommendation. |
| PHP 8.3.31 / Laravel 12.77.0 / Testbench 10.14.0 / PHPUnit 11.5.58 | Resolved in the isolated temporary copy without disabling security blocking. | 31 tests, 102 assertions passed. |
| PHP 8.4.22 / Laravel 13.46.0 / Testbench 11.4.0 / PHPUnit 12.5.48 | Clean Composer resolution into `/tmp/laravel-fawry-test-vendor`. | 31 tests, 102 assertions passed. |

Commands and results:

- `PATH="/tmp/laravel-fawry-test-vendor/bin:/Users/ahmedgamal/Library/Application Support/Herd/bin:/usr/bin:/bin" COMPOSER_VENDOR_DIR=/tmp/laravel-fawry-test-vendor '/Users/ahmedgamal/Library/Application Support/Herd/bin/composer' update --no-interaction --no-progress` — passed; no further lock changes were required.
- `PATH="/tmp/laravel-fawry-test-vendor/bin:/Users/ahmedgamal/Library/Application Support/Herd/bin:/usr/bin:/bin" COMPOSER_VENDOR_DIR=/tmp/laravel-fawry-test-vendor '/Users/ahmedgamal/Library/Application Support/Herd/bin/composer' test -- --bootstrap=/tmp/laravel-fawry-test-vendor/autoload.php` — passed on PHP 8.4.22/Laravel 13: 31 tests, 102 assertions.
- `PATH="/tmp/laravel-fawry-test-vendor/bin:/Users/ahmedgamal/Library/Application Support/Herd/bin:/usr/bin:/bin" COMPOSER_VENDOR_DIR=/tmp/laravel-fawry-test-vendor '/Users/ahmedgamal/Library/Application Support/Herd/bin/composer' run-script format -- src tests config` — passed; Pint 1.32.3 applied no additional changes.
- `PATH="/tmp/laravel-fawry-test-vendor/bin:/Users/ahmedgamal/Library/Application Support/Herd/bin:/usr/bin:/bin" COMPOSER_VENDOR_DIR=/tmp/laravel-fawry-test-vendor '/Users/ahmedgamal/Library/Application Support/Herd/bin/composer' run-script 'format:check' -- src tests config` — passed; Pint reported `passed`.
- `PATH="/tmp/laravel-fawry-test-vendor/bin:/Users/ahmedgamal/Library/Application Support/Herd/bin:/usr/bin:/bin" COMPOSER_VENDOR_DIR=/tmp/laravel-fawry-test-vendor '/Users/ahmedgamal/Library/Application Support/Herd/bin/composer' validate --strict` — passed.
- PHP 8.2/Laravel 11 was resolved in `/tmp/laravel-fawry-matrix-e3fac118` using `PATH="/tmp/laravel-fawry-php82:/tmp/laravel-fawry-matrix-vendor/bin:/Users/ahmedgamal/Library/Application Support/Herd/bin:/usr/bin:/bin" COMPOSER_VENDOR_DIR=/tmp/laravel-fawry-matrix-vendor '/Users/ahmedgamal/Library/Application Support/Herd/bin/php82' '/Users/ahmedgamal/Library/Application Support/Herd/bin/composer' update --with='illuminate/contracts:^11.0' --with='illuminate/http:^11.0' --with='illuminate/support:^11.0' --with='orchestra/testbench:^9.0' --with='phpunit/phpunit:^11.0' --no-security-blocking --no-interaction --no-progress`, then the same environment with `composer test -- --bootstrap=/tmp/laravel-fawry-matrix-vendor/autoload.php` — passed: 31 tests, 102 assertions. `composer validate --strict` and `composer run-script 'format:check' -- src tests config` also passed on this cell.
- PHP 8.3/Laravel 12 used the same temporary copy with `PATH="/tmp/laravel-fawry-php83:/tmp/laravel-fawry-matrix-vendor/bin:/Users/ahmedgamal/Library/Application Support/Herd/bin:/usr/bin:/bin" COMPOSER_VENDOR_DIR=/tmp/laravel-fawry-matrix-vendor '/Users/ahmedgamal/Library/Application Support/Herd/bin/php83' '/Users/ahmedgamal/Library/Application Support/Herd/bin/composer' update --with='illuminate/contracts:^12.0' --with='illuminate/http:^12.0' --with='illuminate/support:^12.0' --with='orchestra/testbench:^10.0' --with='phpunit/phpunit:^11.0' --no-interaction --no-progress`, then the same environment with `composer test -- --bootstrap=/tmp/laravel-fawry-matrix-vendor/autoload.php` — passed: 31 tests, 102 assertions. `composer validate --strict` and `composer run-script 'format:check' -- src tests config` also passed on this cell.
- PHP 8.4/Laravel 13 ran the full suite, `composer validate --strict` and Pint format check listed above; all passed.
- `find src tests config -type f -name '*.php' ! -name '._*' -print0 | xargs -0 '/Users/ahmedgamal/Library/Application Support/Herd/bin/php84' -l` — passed: 41 PHP files.
- `git diff --check` — passed after final source, README, build-report and workflow edits.
- `ruby -e 'require "yaml"; YAML.load_file(".github/workflows/tests.yml")'` — passed; workflow YAML parsed.
- `rg -n '[0-9]{13,19}' src tests README.md config .env.example` — no matches; no full-length numeric card-like fixture values were found.
- `rg -n 'Log::|logger\\(|error_log\\(' src` — no source logging calls found.
- No PHP static-analysis tool or script is configured in the package.

The workflow's PHP 8.2 compatibility job applies the same test-only `--no-security-blocking` exception; Composer advisories remain visible in its output. Laravel 12 and 13 jobs keep the default blocking policy. No matrix cell is untested.

## TODOs

- Confirm direct CARD/3DS request acceptance and callback aliases against the target merchant environment.
- Confirm token-list route and cancel/token response shapes in the target merchant environment.

## Untested

- Live or sandbox credentials, actual money movement, network/TLS interoperability and merchant-specific permissions.
- Merchant acceptance of the requests and responses remains untested; local fixtures do not establish an accepted merchant contract.
- Provider behavior for all payment methods, token operations and HTTP 200 business-error codes.

## What needs a merchant account

1. Confirm direct CARD/3DS request acceptance, 3DS response variants, and the charge reference spelling against the current merchant integration guide.
2. Verify a sandbox PayAtFawry charge, status inquiry, refund and unpaid cancellation with the account's credentials.
3. Send authentic Notification v2 deliveries and confirm raw form/JSON field names, signature, status mapping and deduplication policy.
4. Confirm token operations, response shapes and merchant permissions without sending raw payment-card data through the package.
