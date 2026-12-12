<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Data;

use AhmedGamal\Fawry\Exceptions\FawryException;
use JsonException;

final readonly class Money
{
    public function __construct(public int $minorUnits)
    {
        if ($minorUnits <= 0) {
            throw new FawryException('Money must be a positive amount in minor units.');
        }
    }

    public static function fromDecimal(string $amount): self
    {
        if (! preg_match('/\A(0|[1-9][0-9]*)(?:\.([0-9]{1,2}))?\z/D', $amount, $matches)) {
            throw new FawryException('Money must be a positive decimal amount with at most two fraction digits.');
        }

        $minorUnits = ltrim($matches[1].str_pad($matches[2] ?? '', 2, '0'), '0');
        if ($minorUnits === '' || strlen($minorUnits) > strlen((string) PHP_INT_MAX)
            || (strlen($minorUnits) === strlen((string) PHP_INT_MAX) && strcmp($minorUnits, (string) PHP_INT_MAX) > 0)) {
            throw new FawryException('Money is outside the supported positive amount range.');
        }

        return new self((int) $minorUnits);
    }

    public function format(): string
    {
        return intdiv($this->minorUnits, 100).'.'.str_pad((string) ($this->minorUnits % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * @throws JsonException
     */
    public function jsonNumber(): int|float
    {
        return json_decode($this->format(), false, 512, JSON_THROW_ON_ERROR);
    }
}
