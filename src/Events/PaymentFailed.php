<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Events;

use AhmedGamal\Fawry\Data\VerifiedNotification;

final readonly class PaymentFailed
{
    public function __construct(public VerifiedNotification $notification) {}
}
