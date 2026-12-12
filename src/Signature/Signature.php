<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Signature;

use AhmedGamal\Fawry\Data\CancelRequest;
use AhmedGamal\Fawry\Data\ChargeRequest;
use AhmedGamal\Fawry\Data\RefundRequest;
use AhmedGamal\Fawry\Data\VerifiedNotification;
use AhmedGamal\Fawry\Enums\PaymentMethod;
use AhmedGamal\Fawry\Exceptions\FawryException;
use AhmedGamal\Fawry\Notifications\Notification;

final readonly class Signature
{
    public function __construct(private string $secureKey) {}

    public function charge(ChargeRequest $request, string $merchantCode): string
    {
        if ($request->paymentMethod === PaymentMethod::Card) {
            throw new FawryException('Use a saved-card signature builder for direct card charges.');
        }

        return $this->digest([
            $merchantCode,
            $request->merchantRefNum,
            $request->customerProfileId ?? '',
            $request->paymentMethod->value,
            $request->amount->format(),
        ]);
    }

    public function savedCardCharge(ChargeRequest $request, string $merchantCode): string
    {
        return $this->savedCardDigest($request, $merchantCode);
    }

    public function savedCardCharge3ds(ChargeRequest $request, string $merchantCode, string $returnUrl): string
    {
        return $this->savedCardDigest($request, $merchantCode, $returnUrl);
    }

    public function status(string $merchantCode, string $merchantRefNumber): string
    {
        return $this->digest([$merchantCode, $merchantRefNumber]);
    }

    public function refund(RefundRequest $request, string $merchantCode): string
    {
        return $this->digest([
            $merchantCode,
            $request->referenceNumber,
            $request->amount->format(),
            $request->reason ?? '',
        ]);
    }

    public function cancel(CancelRequest $request, string $merchantAccount): string
    {
        return $this->digest([
            $request->orderRefNo,
            $merchantAccount,
            $request->language->value,
        ]);
    }

    public function listCardTokens(string $merchantCode, string $customerProfileId): string
    {
        return $this->digest([$merchantCode, $customerProfileId]);
    }

    public function deleteCardToken(string $merchantCode, string $customerProfileId, string $cardToken): string
    {
        return $this->digest([$merchantCode, $customerProfileId, $cardToken]);
    }

    public function notification(VerifiedNotification $notification): string
    {
        return $this->digest([
            $notification->fawryRefNumber,
            $notification->merchantRefNumber,
            $notification->paymentAmount->format(),
            $notification->orderAmount->format(),
            $notification->orderStatus->value,
            $notification->paymentMethod->value,
            $notification->paymentReferenceNumber ?? '',
        ]);
    }

    public function notificationV2(Notification $notification): string
    {
        return $this->digest([
            $notification->fawryRefNumber,
            $notification->merchantRefNumber,
            $notification->paymentAmount->format(),
            $notification->orderAmount->format(),
            $notification->signedOrderStatus,
            $notification->signedPaymentMethod,
            $notification->paymentReferenceNumber ?? '',
        ]);
    }

    /** @return array{secureKey: string} */
    public function __debugInfo(): array
    {
        return ['secureKey' => '[redacted]'];
    }

    public static function matches(string $expected, string $actual): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/D', $actual) === 1 && hash_equals($expected, $actual);
    }

    /** @param list<string> $fields */
    private function digest(array $fields): string
    {
        return hash('sha256', implode('', $fields).$this->secureKey);
    }

    private function savedCardDigest(
        ChargeRequest $request,
        string $merchantCode,
        ?string $returnUrl = null,
    ): string {
        if ($request->paymentMethod !== PaymentMethod::Card || $request->cardToken === null
            || trim($request->customerProfileId ?? '') === '') {
            throw new FawryException('A saved card token is required for a card charge.');
        }

        $cvv = $request->cvv();
        if ($cvv === null) {
            throw new FawryException('A CVV is required for a direct saved-card charge.');
        }

        $fields = [
            $merchantCode,
            $request->merchantRefNum,
            $request->customerProfileId ?? '',
            $request->paymentMethod->value,
            $request->amount->format(),
            $request->cardToken->token,
            $cvv,
        ];
        if ($returnUrl !== null) {
            $fields[] = $returnUrl;
        }

        return $this->digest($fields);
    }
}
