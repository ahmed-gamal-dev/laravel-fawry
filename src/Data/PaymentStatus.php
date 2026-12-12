<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Data;

use AhmedGamal\Fawry\Enums\OrderStatus;
use AhmedGamal\Fawry\Exceptions\InvalidResponseException;

final readonly class PaymentStatus
{
    public function __construct(
        public ?string $referenceNumber,
        public string $merchantRefNumber,
        public OrderStatus $orderStatus,
        public int $statusCode,
        public string $statusDescription,
        public ?Money $orderAmount = null,
        public ?Money $paymentAmount = null,
    ) {}

    /** @param array<string, mixed> $payload */
    public static function fromArray(array $payload): self
    {
        $charge = ChargeResponse::fromArray($payload);
        if ($charge->orderStatus === null) {
            throw new InvalidResponseException('Fawry returned a status response missing its order status.');
        }

        return new self(
            $charge->referenceNumber,
            $charge->merchantRefNumber,
            $charge->orderStatus,
            $charge->statusCode,
            $charge->statusDescription,
            $charge->orderAmount,
            $charge->paymentAmount,
        );
    }
}
