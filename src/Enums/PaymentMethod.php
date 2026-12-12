<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Enums;

enum PaymentMethod: string
{
    case PayAtFawry = 'PayAtFawry';
    case Card = 'CARD';
    case MWallet = 'MWALLET';
    case Valu = 'VALU';
    case CashOnDelivery = 'CASH_ON_DELIVERY';
}
