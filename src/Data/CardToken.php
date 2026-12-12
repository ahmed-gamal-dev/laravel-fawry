<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Data;

use AhmedGamal\Fawry\Exceptions\FawryException;

final readonly class CardToken
{
    public function __construct(public string $token)
    {
        if (trim($token) === '') {
            throw new FawryException('A saved card token is required.');
        }
    }

    /** @return array{token: string} */
    public function __debugInfo(): array
    {
        return ['token' => '[redacted]'];
    }
}
