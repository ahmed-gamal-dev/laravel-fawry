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
        private ?string $cvv = null,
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

        if ($paymentMethod === PaymentMethod::Card) {
            if ($cardToken === null) {
                throw new FawryException('Card charges require a saved card token or Fawry hosted checkout.');
            }
            if (trim($customerProfileId ?? '') === '') {
                throw new FawryException('Saved-card charges require a customer profile ID.');
            }
            if ($cvv === null) {
                throw new FawryException('Token-only saved-card charges are no longer supported; provide a CVV for the direct card flow.');
            }
            if (preg_match('/\A[0-9]{3,4}\z/D', $cvv) !== 1) {
                throw new FawryException('A saved-card CVV must be a 3- or 4-digit string.');
            }
        } elseif ($cardToken !== null || $cvv !== null) {
            throw new FawryException('A saved card token and CVV can only be used with the card payment method.');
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
        return [
            ...$this->chargeFields($config),
            'signature' => $signature,
        ];
    }

    /** @return array<string, mixed> */
    public function toSavedCardArray(FawryConfig $config, string $signature): array
    {
        return [
            ...$this->chargeFields($config),
            'cardToken' => $this->requiredCardToken()->token,
            'cvv' => $this->requiredCvv(),
            'signature' => $signature,
        ];
    }

    /** @return array<string, mixed> */
    public function toSavedCard3dsArray(FawryConfig $config, string $signature, string $returnUrl): array
    {
        return [
            ...$this->chargeFields($config),
            'cardToken' => $this->requiredCardToken()->token,
            'cvv' => $this->requiredCvv(),
            'enable3DS' => true,
            'returnUrl' => $returnUrl,
            'signature' => $signature,
        ];
    }

    public function cvv(): ?string
    {
        return $this->cvv;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'merchantRefNum' => $this->merchantRefNum,
            'paymentMethod' => $this->paymentMethod,
            'amount' => $this->amount,
            'customerMobile' => $this->customerMobile,
            'customerEmail' => $this->customerEmail,
            'description' => $this->description,
            'chargeItems' => $this->chargeItems,
            'customerProfileId' => $this->customerProfileId,
        ];
    }

    /** @return array<string, mixed> */
    private function chargeFields(FawryConfig $config): array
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
        ], static fn (mixed $value): bool => $value !== null);
    }

    private function requiredCardToken(): CardToken
    {
        if ($this->paymentMethod !== PaymentMethod::Card || $this->cardToken === null) {
            throw new FawryException('A saved card token is required for a card charge.');
        }

        return $this->cardToken;
    }

    private function requiredCvv(): string
    {
        if ($this->cvv === null) {
            throw new FawryException('A CVV is required for a direct saved-card charge.');
        }

        return $this->cvv;
    }
}
