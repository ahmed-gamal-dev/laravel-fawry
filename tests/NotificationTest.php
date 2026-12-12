<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Tests;

use AhmedGamal\Fawry\Data\VerifiedNotification;
use AhmedGamal\Fawry\Enums\PaymentMethod;
use AhmedGamal\Fawry\Events\NotificationVerified;
use AhmedGamal\Fawry\Events\PaymentPaid;
use AhmedGamal\Fawry\Exceptions\InvalidSignatureException;
use AhmedGamal\Fawry\Fawry;
use AhmedGamal\Fawry\Notifications\NotificationVerifier;
use Illuminate\Support\Facades\Event;

final class NotificationTest extends TestCase
{
    private const MESSAGE_SIGNATURE = 'c86c6e1214c55dbadfeaf6e07f31511b1d1a25f575b008e643bebd76b1c8f278';

    public function test_it_verifies_a_form_encoded_notification_and_dispatches_only_from_handler(): void
    {
        Event::fake();
        $body = http_build_query([
            'fawryRefNumber' => '123456',
            'merchantRefNumber' => '789',
            'paymentAmount' => '12.34',
            'orderAmount' => '10.00',
            'orderStatus' => 'PAID',
            'paymentMethod' => 'PayAtFawry',
            'paymentRefrenceNumber' => '',
            'messageSignature' => self::MESSAGE_SIGNATURE,
        ]);
        $headers = ['Content-Type' => ['application/x-www-form-urlencoded']];

        $verified = $this->app->make(NotificationVerifier::class)->verify($body, $headers);

        self::assertInstanceOf(VerifiedNotification::class, $verified);
        self::assertSame('789', $verified->merchantRefNumber);
        self::assertSame('12.34', $verified->paymentAmount->format());
        Event::assertNothingDispatched();

        $handled = $this->app->make(Fawry::class)->handleNotification($body, $headers);

        self::assertSame('123456', $handled->fawryRefNumber);
        Event::assertDispatched(NotificationVerified::class);
        Event::assertDispatched(PaymentPaid::class);
    }

    public function test_it_verifies_json_numbers_from_the_original_lexical_values(): void
    {
        $body = '{"fawryRefNumber":"123456","orderAmount":10.00,"merchantRefNumber":"789",'
            .'"paymentMethod":"PayAtFawry","paymentAmount":12.34,"orderStatus":"PAID",'
            .'"paymentRefrenceNumber":"","messageSignature":"'.self::MESSAGE_SIGNATURE.'"}';

        $verified = $this->app->make(NotificationVerifier::class)->verify($body, [
            'content-type' => 'application/json; charset=utf-8',
        ]);

        self::assertSame('10.00', $verified->orderAmount->format());
        self::assertSame('12.34', $verified->paymentAmount->format());
    }

    public function test_it_verifies_uppercase_pay_at_fawry_before_mapping_the_method(): void
    {
        $body = http_build_query([
            'fawryRefNumber' => '123456',
            'merchantRefNumber' => '789',
            'paymentAmount' => '12.34',
            'orderAmount' => '10.00',
            'orderStatus' => 'NEW',
            'paymentMethod' => 'PAYATFAWRY',
            'messageSignature' => 'c80345e12252f8c30a7eea5b0011207e74c830aaaa36c59927409d20b0b53bd9',
        ]);

        $verified = $this->app->make(NotificationVerifier::class)->verify($body, [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ]);

        self::assertSame('NEW', $verified->orderStatus->value);
        self::assertSame(PaymentMethod::PayAtFawry, $verified->paymentMethod);
        self::assertNull($verified->paymentReferenceNumber);
    }

    public function test_case_only_changes_to_signed_status_or_method_invalidate_the_original_digest(): void
    {
        Event::fake();
        $fields = [
            'fawryRefNumber' => '123456',
            'merchantRefNumber' => '789',
            'paymentAmount' => '12.34',
            'orderAmount' => '10.00',
            'orderStatus' => 'PAID',
            'paymentMethod' => 'PAYATFAWRY',
            'messageSignature' => '6ced017b8bd03d7c965060144f42f0a4f3050ecd382c82a2ea0465cbfa478ff6',
        ];

        foreach (['paymentMethod' => 'PayAtFawry', 'orderStatus' => 'Paid'] as $field => $value) {
            $tampered = $fields;
            $tampered[$field] = $value;
            try {
                $this->app->make(Fawry::class)->handleNotification(
                    http_build_query($tampered),
                    ['Content-Type' => 'application/x-www-form-urlencoded'],
                );
                self::fail('Case-only changes to signed fields must fail verification.');
            } catch (InvalidSignatureException) {
                Event::assertNothingDispatched();
            }
        }
    }

    public function test_tampering_missing_fields_wrong_case_and_reordered_signature_fail_closed(): void
    {
        $headers = ['Content-Type' => 'application/x-www-form-urlencoded'];
        $base = [
            'fawryRefNumber' => '123456',
            'merchantRefNumber' => '789',
            'paymentAmount' => '12.34',
            'orderAmount' => '10.00',
            'orderStatus' => 'PAID',
            'paymentMethod' => 'PayAtFawry',
            'paymentRefrenceNumber' => '',
            'messageSignature' => self::MESSAGE_SIGNATURE,
        ];

        foreach ([
            'tampered amount' => $base + [],
            'missing merchant reference' => array_diff_key($base, ['merchantRefNumber' => true]),
            'missing signature' => array_diff_key($base, ['messageSignature' => true]),
            'wrong digest case' => [...$base, 'messageSignature' => strtoupper(self::MESSAGE_SIGNATURE)],
            'reordered digest' => [...$base, 'messageSignature' => hash(
                'sha256',
                '12345678910.0012.34PAIDPayAtFawrysecret-key',
            )],
        ] as $case => $fields) {
            if ($case === 'tampered amount') {
                $fields['paymentAmount'] = '12.35';
            }

            try {
                $this->app->make(NotificationVerifier::class)->verify(http_build_query($fields), $headers);
                self::fail('Invalid notifications must not be accepted.');
            } catch (InvalidSignatureException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_conflicting_reference_aliases_and_invalid_callbacks_dispatch_no_events(): void
    {
        Event::fake();
        $fields = [
            'fawryRefNumber' => '123456',
            'merchantRefNumber' => '789',
            'paymentAmount' => '12.34',
            'orderAmount' => '10.00',
            'orderStatus' => 'PAID',
            'paymentMethod' => 'PayAtFawry',
            'messageSignature' => self::MESSAGE_SIGNATURE,
        ];

        foreach ([
            $fields + ['merchantRefNum' => 'different-merchant-ref'],
            $fields + ['referenceNumber' => 'different-fawry-ref'],
            $fields + ['paymentReferenceNumber' => 'different-payment-ref', 'paymentRefrenceNumber' => 'payment-ref'],
        ] as $conflictingFields) {
            try {
                $this->app->make(Fawry::class)->handleNotification(
                    http_build_query($conflictingFields),
                    ['Content-Type' => 'application/x-www-form-urlencoded'],
                );
                self::fail('Conflicting aliases must fail verification.');
            } catch (InvalidSignatureException) {
                Event::assertNothingDispatched();
            }
        }
    }

    public function test_malformed_body_and_duplicate_fields_are_rejected_without_leaking_input(): void
    {
        $verifier = $this->app->make(NotificationVerifier::class);

        foreach ([
            ['{', ['Content-Type' => 'application/json']],
            ['messageSignature=x&messageSignature=y', ['Content-Type' => 'application/x-www-form-urlencoded']],
            ['{"messageSignature":"x","messageSignature":"y"}', ['Content-Type' => 'application/json']],
        ] as [$body, $headers]) {
            try {
                $verifier->verify($body, $headers);
                self::fail('Malformed notifications must fail verification.');
            } catch (InvalidSignatureException $exception) {
                self::assertSame('Fawry notification could not be verified.', $exception->getMessage());
                self::assertStringNotContainsString($body, $exception->getMessage());
            }
        }
    }
}
