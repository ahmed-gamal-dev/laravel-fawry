<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Data;

use AhmedGamal\Fawry\Enums\AuthenticationActionType;
use AhmedGamal\Fawry\Exceptions\InvalidResponseException;

final readonly class AuthenticationAction
{
    private function __construct(
        public AuthenticationActionType $type,
        public string $redirectUrl,
    ) {}

    public static function fromValue(mixed $value): self
    {
        if (! is_array($value)
            || ! isset($value['type'], $value['redirectUrl'])
            || ! is_string($value['type'])
            || ! is_string($value['redirectUrl'])) {
            throw new InvalidResponseException('Fawry returned an invalid authentication action.');
        }

        $type = AuthenticationActionType::tryFrom($value['type']);
        if ($type === null
            || filter_var($value['redirectUrl'], FILTER_VALIDATE_URL) === false
            || strtolower((string) parse_url($value['redirectUrl'], PHP_URL_SCHEME)) !== 'https') {
            throw new InvalidResponseException('Fawry returned an invalid authentication action.');
        }

        return new self($type, $value['redirectUrl']);
    }
}
