<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Enums;

enum OrderStatus: string
{
    case New = 'NEW';
    case Paid = 'PAID';
    case Expired = 'EXPIRED';
    case Canceled = 'CANCELED';
    case Refunded = 'REFUNDED';
    case PartiallyRefunded = 'PARTIAL_REFUNDED';
    case Failed = 'FAILED';
}
