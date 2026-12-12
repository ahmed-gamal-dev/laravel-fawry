<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Tests;

use AhmedGamal\Fawry\Data\CancelRequest;
use AhmedGamal\Fawry\Data\CardToken;
use AhmedGamal\Fawry\Data\ChargeItem;
use AhmedGamal\Fawry\Data\ChargeRequest;
use AhmedGamal\Fawry\Data\Money;
use AhmedGamal\Fawry\Data\RefundRequest;
use AhmedGamal\Fawry\Enums\AuthenticationActionType;
use AhmedGamal\Fawry\Enums\Language;
use AhmedGamal\Fawry\Enums\PaymentMethod;
use AhmedGamal\Fawry\Exceptions\FawryException;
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
            cvv: '012',
        );

        $this->fawry()->chargeSavedCardToken($request);
        $tokens = $this->fawry()->listCardTokens('customer-77');
        $deleted = $this->fawry()->deleteCardToken('customer-77', $tokens[0]);

        self::assertSame('saved-token', $tokens[0]->token);
        self::assertSame(200, $deleted->statusCode);
        Http::assertSent(fn (Request $httpRequest): bool => $httpRequest->method() === 'POST'
            && $httpRequest->data() === [
                'merchantCode' => 'M123',
                'merchantRefNum' => 'merchant-ref-1',
                'customerProfileId' => 'customer-77',
                'paymentMethod' => 'CARD',
                'customerMobile' => '01000000000',
                'customerEmail' => 'buyer@example.test',
                'amount' => 12.34,
                'currencyCode' => 'EGP',
                'description' => 'A test order',
                'language' => 'en-gb',
                'chargeItems' => [[
                    'itemId' => 'item-1',
                    'description' => 'A test item',
                    'price' => 12.34,
                    'quantity' => 1,
                ]],
                'cardToken' => 'saved-token',
                'cvv' => '012',
                'signature' => '6ee47a0b822158b6eb39286cd3cbefb4d71528313a7908132ac996d9d8584453',
            ]);
        Http::assertSent(fn (Request $httpRequest): bool => $httpRequest->method() === 'GET'
            && str_contains($httpRequest->url(), '/ECommerceWeb/Fawry/cards/cardToken')
            && $httpRequest['signature'] === (new Signature('secret-key'))->listCardTokens('M123', 'customer-77'));
        Http::assertSent(fn (Request $httpRequest): bool => $httpRequest->method() === 'DELETE'
            && str_contains($httpRequest->url(), '/ECommerceWeb/Fawry/cards/cardToken')
            && $httpRequest['cardToken'] === 'saved-token'
            && $httpRequest['signature'] === (new Signature('secret-key'))->deleteCardToken('M123', 'customer-77', 'saved-token'));
        Http::assertSentCount(3);
    }

    public function test_direct_3ds_charge_sends_signed_fields_and_returns_authentication_action_without_payment_status(): void
    {
        Http::fake([
            self::BASE_URL.'/ECommerceWeb/Fawry/payments/charge' => Http::response([
                'merchantRefNumber' => 'merchant-ref-1',
                'statusCode' => 200,
                'statusDescription' => 'Authentication required',
                'nextAction' => [
                    'type' => 'THREE_D_SECURE',
                    'redirectUrl' => 'https://atfawry.fawrystaging.com/atfawry/plugin/3ds/test',
                ],
            ]),
        ]);
        $request = $this->savedCardRequest();
        $returnUrl = 'https://merchant.example.test/fawry/return';

        $response = $this->fawry()->chargeSavedCardToken3ds($request, $returnUrl);

        self::assertNull($response->orderStatus);
        self::assertSame(AuthenticationActionType::ThreeDSecure, $response->nextAction?->type);
        self::assertSame(
            'https://atfawry.fawrystaging.com/atfawry/plugin/3ds/test',
            $response->nextAction?->redirectUrl,
        );
        Http::assertSent(fn (Request $httpRequest): bool => $httpRequest->data() === [
            'merchantCode' => 'M123',
            'merchantRefNum' => 'merchant-ref-1',
            'customerProfileId' => 'customer-77',
            'paymentMethod' => 'CARD',
            'customerMobile' => '01000000000',
            'customerEmail' => 'buyer@example.test',
            'amount' => 12.34,
            'currencyCode' => 'EGP',
            'description' => 'A test order',
            'language' => 'en-gb',
            'chargeItems' => [[
                'itemId' => 'item-1',
                'description' => 'A test item',
                'price' => 12.34,
                'quantity' => 1,
            ]],
            'cardToken' => 'saved-token',
            'cvv' => '012',
            'enable3DS' => true,
            'returnUrl' => $returnUrl,
            'signature' => '25e0feb64fe5033b71c5fbee471ba79a8d3f40311cdacc3c77e76195607af472',
        ]);
        Http::assertSentCount(1);
    }

    public function test_saved_card_variants_reject_missing_fields_and_redact_sensitive_debug_values(): void
    {
        Http::preventStrayRequests();

        try {
            $this->savedCardRequest(cvv: null);
            self::fail('Token-only saved-card requests must be rejected.');
        } catch (FawryException $exception) {
            self::assertStringContainsString('no longer supported', $exception->getMessage());
        }

        try {
            $this->savedCardRequest(customerProfileId: '');
            self::fail('Saved-card requests require a customer profile ID.');
        } catch (FawryException) {
            self::assertTrue(true);
        }

        $request = $this->savedCardRequest();
        try {
            $this->fawry()->createCharge($request);
            self::fail('Card charges must use an explicit saved-card flow.');
        } catch (FawryException) {
            Http::assertNothingSent();
        }

        try {
            $this->fawry()->chargeSavedCardToken3ds($request, '');
            self::fail('3DS requests require a return URL.');
        } catch (FawryException) {
            self::assertTrue(true);
        }

        ob_start();
        var_dump($request, new Signature('secret-key'), new CardToken('saved-token'));
        $debugOutput = ob_get_clean();

        self::assertStringNotContainsString('012', $debugOutput);
        self::assertStringNotContainsString('saved-token', $debugOutput);
        self::assertStringNotContainsString('secret-key', $debugOutput);
        Http::assertNothingSent();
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

        $reason = 'سبب تجريبي';
        $refund = $this->fawry()->refund(new RefundRequest('FWRY-123', new Money(567), $reason));
        $cancel = $this->fawry()->cancelUnpaidOrder(new CancelRequest('FWRY-123', Language::English));

        self::assertSame(200, $refund->statusCode);
        self::assertSame(200, $cancel->statusCode);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE_URL.'/ECommerceWeb/Fawry/payments/refund'
            && $request->method() === 'POST'
            && $request['referenceNumber'] === 'FWRY-123'
            && $request['refundAmount'] === 5.67
            && ! array_key_exists('merchantRefNumber', $request->data())
            && $request['reason'] === $reason
            && $request['signature'] === 'f4a9a5d01bb404655c14bcaff9a64ea2e17d0d8f8e14c102bd9d64a230b7a757');
        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE_URL.'/ECommerceWeb/api/orders/cancel-unpaid-order'
            && $request['merchantAccount'] === 'M123'
            && $request['orderRefNo'] === 'FWRY-123'
            && ! array_key_exists('referenceNumber', $request->data())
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

    private function savedCardRequest(?string $cvv = '012', ?string $customerProfileId = 'customer-77'): ChargeRequest
    {
        return new ChargeRequest(
            'merchant-ref-1',
            PaymentMethod::Card,
            new Money(1234),
            '01000000000',
            'buyer@example.test',
            'A test order',
            [new ChargeItem('item-1', 'A test item', new Money(1234), 1)],
            customerProfileId: $customerProfileId,
            cardToken: new CardToken('saved-token'),
            cvv: $cvv,
        );
    }
}
