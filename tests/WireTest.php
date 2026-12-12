<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Tests;

use AhmedGamal\Fawry\Data\CancelRequest;
use AhmedGamal\Fawry\Data\CardToken;
use AhmedGamal\Fawry\Data\ChargeItem;
use AhmedGamal\Fawry\Data\ChargeRequest;
use AhmedGamal\Fawry\Data\Money;
use AhmedGamal\Fawry\Data\RefundRequest;
use AhmedGamal\Fawry\Enums\Language;
use AhmedGamal\Fawry\Enums\PaymentMethod;
use AhmedGamal\Fawry\Signature\Signature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

final class WireTest extends TestCase
{
    public function test_pay_at_fawry_charge_and_status_inquiry_use_documented_fields(): void
    {
        Http::fake([
            self::BASE_URL.'/ECommerceWeb/Fawry/payments/charge' => Http::response($this->paymentPayload()),
            self::BASE_URL.'/ECommerceWeb/Fawry/payments/status/v2*' => Http::response($this->paymentPayload('PAID')),
        ]);

        $charge = $this->fawry()->createCharge($this->chargeRequest());
        $status = $this->fawry()->getPaymentStatus($charge->merchantRefNumber);

        self::assertSame('FWRY-123', $charge->referenceNumber);
        self::assertSame('merchant-ref-1', $status->merchantRefNumber);
        self::assertSame('PAID', $status->orderStatus->value);
        self::assertSame(200, $status->statusCode);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE_URL.'/ECommerceWeb/Fawry/payments/charge'
            && $request->method() === 'POST'
            && $request['merchantCode'] === 'M123'
            && $request['merchantRefNum'] === 'merchant-ref-1'
            && $request['paymentMethod'] === 'PayAtFawry'
            && $request['amount'] === 12.34
            && $request['signature'] === '605a0d2008720f93bebb6a879fe0d52803a055d9af077af2507d4ed4c6cd2828');
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && str_contains($request->url(), '/ECommerceWeb/Fawry/payments/status/v2')
            && $request->hasHeader('Accept', 'application/json')
            && $request['merchantCode'] === 'M123'
            && $request['merchantRefNumber'] === 'merchant-ref-1'
            && $request['signature'] === (new Signature('secret-key'))->status('M123', 'merchant-ref-1'));
        Http::assertSentCount(2);
    }

    public function test_saved_card_token_charge_and_token_management_use_signed_requests(): void
    {
        Http::fake([
            self::BASE_URL.'/ECommerceWeb/Fawry/payments/charge' => Http::response($this->paymentPayload()),
            self::BASE_URL.'/ECommerceWeb/Fawry/cards/cardToken*' => Http::sequence()
                ->push(['statusCode' => 200, 'customerTokenList' => [['cardToken' => 'saved-token']]])
                ->push(['statusCode' => 200, 'statusDescription' => 'Operation done successfully']),
        ]);
        $request = new ChargeRequest(
            'merchant-ref-1',
            PaymentMethod::Card,
            new Money(1234),
            '01000000000',
            'buyer@example.test',
            'A test order',
            [new ChargeItem('item-1', 'A test item', new Money(1234), 1)],
            customerProfileId: 'customer-77',
            cardToken: new CardToken('saved-token'),
        );

        $this->fawry()->chargeSavedCardToken($request);
        $tokens = $this->fawry()->listCardTokens('customer-77');
        $deleted = $this->fawry()->deleteCardToken('customer-77', $tokens[0]);

        self::assertSame('saved-token', $tokens[0]->token);
        self::assertSame(200, $deleted->statusCode);
        Http::assertSent(fn (Request $httpRequest): bool => $httpRequest->method() === 'POST'
            && $httpRequest['cardToken'] === 'saved-token'
            && $httpRequest['signature'] === (new Signature('secret-key'))->charge($request, 'M123'));
        Http::assertSent(fn (Request $httpRequest): bool => $httpRequest->method() === 'GET'
            && str_contains($httpRequest->url(), '/ECommerceWeb/Fawry/cards/cardToken')
            && $httpRequest['signature'] === (new Signature('secret-key'))->listCardTokens('M123', 'customer-77'));
        Http::assertSent(fn (Request $httpRequest): bool => $httpRequest->method() === 'DELETE'
            && str_contains($httpRequest->url(), '/ECommerceWeb/Fawry/cards/cardToken')
            && $httpRequest['cardToken'] === 'saved-token'
            && $httpRequest['signature'] === (new Signature('secret-key'))->deleteCardToken('M123', 'customer-77', 'saved-token'));
        Http::assertSentCount(3);
    }

    public function test_refund_and_cancel_send_their_distinct_signature_orders(): void
    {
        Http::fake([
            self::BASE_URL.'/ECommerceWeb/Fawry/payments/refund' => Http::response([
                'statusCode' => 200,
                'statusDescription' => 'Operation done successfully',
            ]),
            self::BASE_URL.'/ECommerceWeb/api/orders/cancel-unpaid-order' => Http::response([
                'statusCode' => 200,
                'statusDescription' => 'Operation done successfully',
            ]),
        ]);

        $refund = $this->fawry()->refund(new RefundRequest('FWRY-123', new Money(567), 'partial'));
        $cancel = $this->fawry()->cancelUnpaidOrder(new CancelRequest('FWRY-123', Language::English));

        self::assertSame(200, $refund->statusCode);
        self::assertSame(200, $cancel->statusCode);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE_URL.'/ECommerceWeb/Fawry/payments/refund'
            && $request->method() === 'POST'
            && $request['referenceNumber'] === 'FWRY-123'
            && $request['refundAmount'] === 5.67
            && $request['signature'] === (new Signature('secret-key'))->refund(
                new RefundRequest('FWRY-123', new Money(567), 'partial'),
                'M123',
            ));
        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE_URL.'/ECommerceWeb/api/orders/cancel-unpaid-order'
            && $request['merchantAccount'] === 'M123'
            && $request['orderRefNo'] === 'FWRY-123'
            && $request['lang'] === 'en-gb'
            && $request['signature'] === (new Signature('secret-key'))->cancel(
                new CancelRequest('FWRY-123', Language::English),
                'M123',
            ));
        Http::assertSentCount(2);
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
            customerProfileId: 'customer-77',
        );
    }
}
