<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Data;

use AhmedGamal\Fawry\Enums\OrderStatus;
use AhmedGamal\Fawry\Enums\PaymentMethod;

final readonly class VerifiedNotification
{
    public function __construct(
        public string $fawryRefNumber,
        public string $merchantRefNumber,
        public Money $paymentAmount,
        public Money $orderAmount,
        public OrderStatus $orderStatus,
        public PaymentMethod $paymentMethod,
        public ?string $paymentReferenceNumber,
        public string $messageSignature,
    ) {}
}
