<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Events;

use AhmedGamal\Fawry\Data\VerifiedNotification;

final readonly class PaymentRefunded
{
    public function __construct(public VerifiedNotification $notification) {}
}
