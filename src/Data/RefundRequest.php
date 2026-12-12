<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Data;

use AhmedGamal\Fawry\Exceptions\FawryException;

final readonly class RefundRequest
{
    public function __construct(
        public string $referenceNumber,
        public Money $amount,
        public ?string $reason = null,
    ) {
        if (trim($referenceNumber) === '') {
            throw new FawryException('A Fawry payment reference is required for refund.');
        }
    }
}
