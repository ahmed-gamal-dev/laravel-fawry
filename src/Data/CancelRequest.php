<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Data;

use AhmedGamal\Fawry\Enums\Language;
use AhmedGamal\Fawry\Exceptions\FawryException;

final readonly class CancelRequest
{
    public function __construct(public string $orderRefNo, public Language $language)
    {
        if (trim($orderRefNo) === '') {
            throw new FawryException('A Fawry order reference is required for cancellation.');
        }
    }
}
