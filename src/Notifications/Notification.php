<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Notifications;

use AhmedGamal\Fawry\Data\Money;
use AhmedGamal\Fawry\Data\VerifiedNotification;
use AhmedGamal\Fawry\Enums\OrderStatus;
use AhmedGamal\Fawry\Enums\PaymentMethod;
use AhmedGamal\Fawry\Exceptions\FawryException;
use AhmedGamal\Fawry\Exceptions\InvalidSignatureException;

final readonly class Notification
{
    private function __construct(
        public string $fawryRefNumber,
        public string $merchantRefNumber,
        public Money $paymentAmount,
        public Money $orderAmount,
        public string $signedOrderStatus,
        public string $signedPaymentMethod,
        public ?string $paymentReferenceNumber,
        public string $messageSignature,
    ) {}

    /** @param array<string, string> $fields */
    public static function fromFields(array $fields): self
    {
        $merchantRefNumber = self::alias($fields, ['merchantRefNumber', 'merchantRefNum']);
        $fawryRefNumber = self::alias($fields, ['fawryRefNumber', 'referenceNumber']);
        $paymentReferenceNumber = self::optionalAlias($fields, ['paymentRefrenceNumber', 'paymentReferenceNumber']);

        try {
            return new self(
                $fawryRefNumber,
                $merchantRefNumber,
                Money::fromDecimal(self::required($fields, 'paymentAmount')),
                Money::fromDecimal(self::required($fields, 'orderAmount')),
                self::required($fields, 'orderStatus'),
                self::required($fields, 'paymentMethod'),
                $paymentReferenceNumber,
                self::required($fields, 'messageSignature'),
            );
        } catch (FawryException) {
            throw new InvalidSignatureException('Fawry notification could not be verified.');
        }
    }

    public function verified(): VerifiedNotification
    {
        $status = OrderStatus::tryFrom($this->signedOrderStatus);
        $method = $this->signedPaymentMethod === 'PAYATFAWRY'
            ? PaymentMethod::PayAtFawry
            : PaymentMethod::tryFrom($this->signedPaymentMethod);
        if ($status === null || $method === null) {
            throw new InvalidSignatureException('Fawry notification could not be verified.');
        }

        return new VerifiedNotification(
            $this->fawryRefNumber,
            $this->merchantRefNumber,
            $this->paymentAmount,
            $this->orderAmount,
            $status,
            $method,
            $this->paymentReferenceNumber,
            $this->messageSignature,
        );
    }

    /** @param array<string, string> $fields */
    private static function required(array $fields, string $key): string
    {
        if (! array_key_exists($key, $fields) || $fields[$key] === '') {
            throw new InvalidSignatureException('Fawry notification could not be verified.');
        }

        return $fields[$key];
    }

    /** @param array<string, string> $fields
     * @param  list<string>  $keys
     */
    private static function alias(array $fields, array $keys): string
    {
        $found = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $fields)) {
                $found[] = $fields[$key];
            }
        }
        if (count($found) !== 1 || $found[0] === '') {
            throw new InvalidSignatureException('Fawry notification could not be verified.');
        }

        return $found[0];
    }

    /** @param array<string, string> $fields
     * @param  list<string>  $keys
     */
    private static function optionalAlias(array $fields, array $keys): ?string
    {
        $found = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $fields)) {
                $found[] = $fields[$key];
            }
        }
        if (count($found) > 1) {
            throw new InvalidSignatureException('Fawry notification could not be verified.');
        }

        return $found[0] ?? null;
    }
}
