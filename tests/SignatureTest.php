<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Tests;

use AhmedGamal\Fawry\Data\CancelRequest;
use AhmedGamal\Fawry\Data\CardToken;
use AhmedGamal\Fawry\Data\ChargeItem;
use AhmedGamal\Fawry\Data\ChargeRequest;
use AhmedGamal\Fawry\Data\Money;
use AhmedGamal\Fawry\Data\RefundRequest;
use AhmedGamal\Fawry\Data\VerifiedNotification;
use AhmedGamal\Fawry\Enums\Language;
use AhmedGamal\Fawry\Enums\OrderStatus;
use AhmedGamal\Fawry\Enums\PaymentMethod;
use AhmedGamal\Fawry\Signature\Signature;

final class SignatureTest extends TestCase
{
    public function test_charge_status_refund_and_cancel_match_independent_vectors(): void
    {
        $signature = new Signature('secret-key');
        $item = new ChargeItem('item-1', 'A test item', new Money(1234), 1);
        $charge = new ChargeRequest(
            'ref-001',
            PaymentMethod::PayAtFawry,
            new Money(1234),
            '01000000000',
            'buyer@example.test',
            'A test order',
            [$item],
            customerProfileId: 'customer-77',
        );

        self::assertSame(
            '1fab4cad8ead4939c594278ec8d32806c380936453febc3c7c7864d4ae42f150',
            $signature->charge($charge, 'M123'),
        );
        self::assertSame(
            '5bc99907244e92d2bdf3ac915b7e54a8ffdd5ce9136019bffe4b862bb2879993',
            $signature->status('M123', 'status-456'),
        );
        self::assertSame(
            '38f86500b0bb1bfd43049eebb5d6ca5bbc6222eb71e955bc44574a331e588167',
            $signature->refund(new RefundRequest('fawry-ref-9', new Money(567), 'partial'), 'M123'),
        );
        self::assertSame(
            '5df508608f7a3c778b89db4f07f1d44720fe01f5883b9ceb59daeb76d605df57',
            $signature->cancel(new CancelRequest('ref-cancel', Language::Arabic), 'M123'),
        );
    }

    public function test_saved_card_and_3ds_signatures_match_independent_vectors(): void
    {
        $request = new ChargeRequest(
            'merchant-ref-1',
            PaymentMethod::Card,
            new Money(1234),
            '01000000000',
            'buyer@example.test',
            'A test order',
            [$this->chargeItem()],
            customerProfileId: 'customer-77',
            cardToken: new CardToken('saved-token'),
            cvv: '012',
        );
        $signature = new Signature('secret-key');

        self::assertSame(
            '6ee47a0b822158b6eb39286cd3cbefb4d71528313a7908132ac996d9d8584453',
            $signature->savedCardCharge($request, 'M123'),
        );
        self::assertSame(
            '25e0feb64fe5033b71c5fbee471ba79a8d3f40311cdacc3c77e76195607af472',
            $signature->savedCardCharge3ds($request, 'M123', 'https://merchant.example.test/fawry/return'),
        );
    }

    public function test_notification_signature_matches_independent_vector_and_uses_two_decimals(): void
    {
        $notification = new VerifiedNotification(
            '123456',
            '789',
            new Money(1234),
            new Money(1000),
            OrderStatus::Paid,
            PaymentMethod::PayAtFawry,
            null,
            'ignored-until-verified',
        );
        $signature = new Signature('secret-key');

        self::assertSame(
            'c86c6e1214c55dbadfeaf6e07f31511b1d1a25f575b008e643bebd76b1c8f278',
            $signature->notification($notification),
        );
        self::assertSame('12.30', Money::fromDecimal('12.3')->format());
        self::assertNotSame(
            $signature->notification($notification),
            hash('sha256', '12345678912.310.00PAIDPayAtFawrysecret-key'),
        );
    }

    public function test_signature_comparison_is_strict_about_digest_case_and_content(): void
    {
        $expected = 'c86c6e1214c55dbadfeaf6e07f31511b1d1a25f575b008e643bebd76b1c8f278';

        self::assertTrue(Signature::matches($expected, $expected));
        self::assertFalse(Signature::matches($expected, strtoupper($expected)));
        self::assertFalse(Signature::matches($expected, str_repeat('0', 64)));
        self::assertFalse(Signature::matches($expected, ''));
    }

    private function chargeItem(): ChargeItem
    {
        return new ChargeItem('item-1', 'A test item', new Money(1234), 1);
    }
}
