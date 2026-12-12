<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Data;

use AhmedGamal\Fawry\Exceptions\InvalidResponseException;

final readonly class CardTokenResponse
{
    public function __construct(public int $statusCode, public string $statusDescription) {}

    /** @param array<string, mixed> $payload */
    public static function fromArray(array $payload): self
    {
        $code = $payload['statusCode'] ?? null;
        $description = $payload['statusDescription'] ?? null;
        if ((! is_int($code) && ! (is_string($code) && ctype_digit($code)))
            || ! is_string($description) || trim($description) === '') {
            throw new InvalidResponseException('Fawry returned an incomplete card-token response.');
        }

        return new self((int) $code, $description);
    }
}
