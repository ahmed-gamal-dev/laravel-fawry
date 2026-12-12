<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Data;

use AhmedGamal\Fawry\Enums\PaymentMethod;
use AhmedGamal\Fawry\Exceptions\FawryException;
use AhmedGamal\Fawry\FawryConfig;

final readonly class ChargeRequest
{
    /** @param list<ChargeItem> $chargeItems */
    public function __construct(
        public string $merchantRefNum,
        public PaymentMethod $paymentMethod,
        public Money $amount,
        public string $customerMobile,
        public string $customerEmail,
        public string $description,
        public array $chargeItems,
        public ?string $customerProfileId = null,
        public ?string $customerName = null,
        public ?int $paymentExpiry = null,
        public ?string $orderWebHookUrl = null,
        public ?CardToken $cardToken = null,
    ) {
        if (trim($merchantRefNum) === '' || trim($customerMobile) === '' || trim($description) === ''
            || filter_var($customerEmail, FILTER_VALIDATE_EMAIL) === false
            || $chargeItems === [] || ! array_is_list($chargeItems)) {
            throw new FawryException('Charge requires a merchant reference, customer details, description and item list.');
        }

        foreach ($chargeItems as $item) {
            if (! $item instanceof ChargeItem) {
                throw new FawryException('Every charge item must be a ChargeItem value.');
            }
        }

        if ($paymentMethod === PaymentMethod::Card && $cardToken === null) {
            throw new FawryException('Card charges require a saved card token or Fawry hosted checkout.');
        }
        if ($paymentMethod !== PaymentMethod::Card && $cardToken !== null) {
            throw new FawryException('A saved card token can only be used with the card payment method.');
        }
        if ($paymentExpiry !== null && $paymentExpiry <= 0) {
            throw new FawryException('Payment expiry must be a positive epoch-millisecond value.');
        }
        if ($orderWebHookUrl !== null && (filter_var($orderWebHookUrl, FILTER_VALIDATE_URL) === false
            || parse_url($orderWebHookUrl, PHP_URL_SCHEME) !== 'https')) {
            throw new FawryException('The order notification URL must be an absolute HTTPS URL.');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(FawryConfig $config, string $signature): array
    {
        return array_filter([
            'merchantCode' => $config->merchantCode(),
            'merchantRefNum' => $this->merchantRefNum,
            'customerProfileId' => $this->customerProfileId,
            'paymentMethod' => $this->paymentMethod->value,
            'customerName' => $this->customerName,
            'customerMobile' => $this->customerMobile,
            'customerEmail' => $this->customerEmail,
            'amount' => $this->amount->jsonNumber(),
            'currencyCode' => $config->currency(),
            'paymentExpiry' => $this->paymentExpiry,
            'description' => $this->description,
            'language' => $config->language()->value,
            'chargeItems' => array_map(static fn (ChargeItem $item): array => $item->toArray(), $this->chargeItems),
            'orderWebHookUrl' => $this->orderWebHookUrl,
            'cardToken' => $this->cardToken?->token,
            'signature' => $signature,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
