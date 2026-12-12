<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Data;

use AhmedGamal\Fawry\Exceptions\FawryException;

final readonly class ChargeItem
{
    public function __construct(
        public string $itemId,
        public string $description,
        public Money $price,
        public int $quantity,
    ) {
        if (trim($itemId) === '' || trim($description) === '' || $quantity < 1) {
            throw new FawryException('Charge items require an ID, description and positive quantity.');
        }
    }

    /** @return array{itemId: string, description: string, price: int|float, quantity: int} */
    public function toArray(): array
    {
        return [
            'itemId' => $this->itemId,
            'description' => $this->description,
            'price' => $this->price->jsonNumber(),
            'quantity' => $this->quantity,
        ];
    }
}
