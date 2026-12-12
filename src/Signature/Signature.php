<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Signature;

use AhmedGamal\Fawry\Data\CancelRequest;
use AhmedGamal\Fawry\Data\ChargeRequest;
use AhmedGamal\Fawry\Data\RefundRequest;
use AhmedGamal\Fawry\Data\VerifiedNotification;

final readonly class Signature
{
    public function __construct(private string $secureKey) {}

    public function charge(ChargeRequest $request, string $merchantCode): string
    {
        return $this->digest([
            $merchantCode,
            $request->merchantRefNum,
            $request->customerProfileId ?? '',
            $request->paymentMethod->value,
            $request->amount->format(),
        ]);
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

    public static function matches(string $expected, string $actual): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/D', $actual) === 1 && hash_equals($expected, $actual);
    }

    /** @param list<string> $fields */
    private function digest(array $fields): string
    {
        return hash('sha256', implode('', $fields).$this->secureKey);
    }
}
