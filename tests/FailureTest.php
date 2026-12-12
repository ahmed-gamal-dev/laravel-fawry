<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Tests;

use AhmedGamal\Fawry\Data\CardToken;
use AhmedGamal\Fawry\Data\ChargeItem;
use AhmedGamal\Fawry\Data\ChargeRequest;
use AhmedGamal\Fawry\Data\ChargeResponse;
use AhmedGamal\Fawry\Data\Money;
use AhmedGamal\Fawry\Enums\PaymentMethod;
use AhmedGamal\Fawry\Exceptions\ApiException;
use AhmedGamal\Fawry\Exceptions\ConfigurationException;
use AhmedGamal\Fawry\Exceptions\FawryException;
use AhmedGamal\Fawry\Exceptions\InvalidResponseException;
use AhmedGamal\Fawry\FawryConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

final class FailureTest extends TestCase
{
    public function test_http_errors_are_typed_without_exposing_provider_payload(): void
    {
        Http::fake([
            self::BASE_URL.'/ECommerceWeb/Fawry/payments/status/v2*' => Http::response([
                'statusCode' => 9919,
                'statusDescription' => 'Invalid signature',
                'sensitive' => 'not for exception message',
            ], 401),
        ]);

        try {
            $this->fawry()->getPaymentStatus('merchant-ref-1');
            self::fail('HTTP errors must throw.');
        } catch (ApiException $exception) {
            self::assertSame(9919, $exception->providerStatusCode);
            self::assertSame('Invalid signature', $exception->providerStatusDescription);
            self::assertStringNotContainsString('secret-key', $exception->getMessage());
            self::assertStringNotContainsString('sensitive', $exception->getMessage());
        }
    }

    public function test_authentication_action_cannot_be_returned_with_a_paid_order_status(): void
    {
        $this->expectException(InvalidResponseException::class);

        ChargeResponse::fromArray([
            'merchantRefNumber' => 'merchant-ref-1',
            'orderStatus' => 'PAID',
            'statusCode' => 200,
            'statusDescription' => 'Authentication required',
            'nextAction' => [
                'type' => 'THREE_D_SECURE',
                'redirectUrl' => 'https://atfawry.fawrystaging.com/atfawry/plugin/3ds/test',
            ],
        ]);
    }

    public function test_http_200_with_provider_failure_code_is_not_success(): void
    {
        Http::fake([
            self::BASE_URL.'/ECommerceWeb/Fawry/payments/charge' => Http::response([
                'statusCode' => 9901,
                'statusDescription' => 'Authentication failed',
            ], 200),
        ]);

        try {
            $this->fawry()->createCharge($this->chargeRequest());
            self::fail('A failed provider statusCode must throw.');
        } catch (ApiException $exception) {
            self::assertSame(9901, $exception->providerStatusCode);
            self::assertSame('Authentication failed', $exception->providerStatusDescription);
        }
    }

    public function test_malformed_json_and_missing_response_fields_are_rejected(): void
    {
        Http::fake([
            self::BASE_URL.'/ECommerceWeb/Fawry/payments/charge' => Http::sequence()
                ->push('<html>invalid</html>', 200, ['Content-Type' => 'text/html'])
                ->push(['statusCode' => 200, 'statusDescription' => 'Done']),
        ]);

        try {
            $this->fawry()->createCharge($this->chargeRequest());
            self::fail('Malformed JSON must throw.');
        } catch (InvalidResponseException) {
            self::assertTrue(true);
        }

        try {
            $this->fawry()->createCharge($this->chargeRequest());
            self::fail('A charge response without required order status fields must throw.');
        } catch (InvalidResponseException) {
            self::assertTrue(true);
        }
        Http::assertSentCount(2);
    }

    public function test_transport_failure_does_not_retry_a_mutating_request(): void
    {
        $attempts = 0;
        Http::fake([
            self::BASE_URL.'/ECommerceWeb/Fawry/payments/charge' => function () use (&$attempts) {
                $attempts++;
                throw new ConnectionException('simulated connection failure');
            },
        ]);

        try {
            $this->fawry()->createCharge($this->chargeRequest());
            self::fail('Transport failures must throw.');
        } catch (FawryException $exception) {
            self::assertSame(1, $attempts);
            self::assertSame(
                'The Fawry request could not be completed due to a transport failure.',
                $exception->getMessage(),
            );
        }
    }

    #[DataProvider('invalidConfigurations')]
    public function test_invalid_config_is_rejected_without_echoing_secrets(string $key, mixed $value): void
    {
        Http::preventStrayRequests();
        $this->app['config']->set('fawry.'.$key, $value);
        $this->app->forgetInstance(FawryConfig::class);

        try {
            $this->app->make(FawryConfig::class);
            self::fail('Invalid configuration must throw.');
        } catch (ConfigurationException $exception) {
            self::assertStringNotContainsString('secret-key', $exception->getMessage());
            Http::assertNothingSent();
        }
    }

    public static function invalidConfigurations(): array
    {
        return [
            'missing merchant' => ['merchant_code', ''],
            'missing key' => ['secure_key', ''],
            'unknown environment' => ['environment', 'production-ish'],
            'insecure URL' => ['base_url', 'http://example.test'],
            'path in URL' => ['base_url', 'https://example.test/path'],
            'unsupported language' => ['language', 'fr-fr'],
            'invalid timeout' => ['timeout', 0],
        ];
    }

    public function test_invalid_user_input_fails_before_network_requests(): void
    {
        Http::preventStrayRequests();

        try {
            new Money(0);
            self::fail('Zero-value money must throw.');
        } catch (FawryException) {
            Http::assertNothingSent();
        }
    }

    public function test_saved_card_data_is_rejected_for_unrelated_payment_methods(): void
    {
        Http::preventStrayRequests();

        foreach ([
            ['cardToken' => new CardToken('saved-token')],
            ['cvv' => '012'],
        ] as $sensitiveFields) {
            try {
                new ChargeRequest(
                    'merchant-ref-1',
                    PaymentMethod::PayAtFawry,
                    new Money(1234),
                    '01000000000',
                    'buyer@example.test',
                    'A test order',
                    [new ChargeItem('item-1', 'A test item', new Money(1234), 1)],
                    ...$sensitiveFields,
                );
                self::fail('Saved-card data must not be accepted for another payment method.');
            } catch (FawryException) {
                Http::assertNothingSent();
            }
        }
    }

    public function test_final_charge_responses_still_require_an_order_status_without_authentication_action(): void
    {
        try {
            ChargeResponse::fromArray([
                'merchantRefNumber' => 'merchant-ref-1',
                'statusCode' => 200,
                'statusDescription' => 'Operation done successfully',
            ]);
            self::fail('Final charge responses require the provider order status.');
        } catch (InvalidResponseException) {
            self::assertTrue(true);
        }
    }

    private function chargeRequest(): ChargeRequest
    {
        return new ChargeRequest(
            'merchant-ref-1',
            PaymentMethod::PayAtFawry,
            new Money(1234),
            '01000000000',
            'buyer@example.test',
            'A test order',
            [new ChargeItem('item-1', 'A test item', new Money(1234), 1)],
        );
    }
}
