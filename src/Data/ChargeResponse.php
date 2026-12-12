<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Data;

use AhmedGamal\Fawry\Enums\OrderStatus;
use AhmedGamal\Fawry\Exceptions\FawryException;
use AhmedGamal\Fawry\Exceptions\InvalidResponseException;

final readonly class ChargeResponse
{
    public function __construct(
        public ?string $referenceNumber,
        public string $merchantRefNumber,
        public ?OrderStatus $orderStatus,
        public int $statusCode,
        public string $statusDescription,
        public ?Money $orderAmount = null,
        public ?Money $paymentAmount = null,
        public ?string $paymentMethod = null,
        public ?int $paymentTime = null,
        public ?AuthenticationAction $nextAction = null,
    ) {}

    /** @param array<string, mixed> $payload */
    public static function fromArray(array $payload): self
    {
        $nextAction = array_key_exists('nextAction', $payload) && $payload['nextAction'] !== null
            ? AuthenticationAction::fromValue($payload['nextAction'])
            : null;

        return new self(
            self::optionalString($payload, 'referenceNumber'),
            self::requiredString($payload, 'merchantRefNumber'),
            self::status($payload, $nextAction),
            self::integer($payload, 'statusCode'),
            self::requiredString($payload, 'statusDescription'),
            self::money($payload, 'orderAmount'),
            self::money($payload, 'paymentAmount'),
            self::optionalString($payload, 'paymentMethod'),
            isset($payload['paymentTime']) && is_int($payload['paymentTime']) ? $payload['paymentTime'] : null,
            $nextAction,
        );
    }

    /** @param array<string, mixed> $payload */
    private static function status(array $payload, ?AuthenticationAction $nextAction): ?OrderStatus
    {
        if (! array_key_exists('orderStatus', $payload) && $nextAction !== null) {
            return null;
        }

        $value = self::requiredString($payload, 'orderStatus');
        $status = OrderStatus::tryFrom(strtoupper($value));
        if ($status === null) {
            throw new InvalidResponseException('Fawry returned an unrecognized order status.');
        }
        if ($nextAction !== null && $status === OrderStatus::Paid) {
            throw new InvalidResponseException('Fawry returned a paid status with an unfinished authentication action.');
        }

        return $status;
    }

    /** @param array<string, mixed> $payload */
    private static function requiredString(array $payload, string $key): string
    {
        if (! isset($payload[$key]) || ! is_string($payload[$key]) || trim($payload[$key]) === '') {
            throw new InvalidResponseException('Fawry returned a response missing a required field.');
        }

        return $payload[$key];
    }

    /** @param array<string, mixed> $payload */
    private static function optionalString(array $payload, string $key): ?string
    {
        if (! array_key_exists($key, $payload) || $payload[$key] === null) {
            return null;
        }
        if (! is_string($payload[$key])) {
            throw new InvalidResponseException('Fawry returned an invalid response field.');
        }

        return $payload[$key];
    }

    /** @param array<string, mixed> $payload */
    private static function integer(array $payload, string $key): int
    {
        $value = $payload[$key] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        throw new InvalidResponseException('Fawry returned an invalid response code.');
    }

    /** @param array<string, mixed> $payload */
    private static function money(array $payload, string $key): ?Money
    {
        $value = $payload[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            throw new InvalidResponseException('Fawry returned an invalid amount.');
        }

        try {
            return Money::fromDecimal((string) $value);
        } catch (FawryException $exception) {
            throw new InvalidResponseException('Fawry returned an invalid amount.', $exception);
        }
    }
}
