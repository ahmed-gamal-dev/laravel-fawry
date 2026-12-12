<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Exceptions;

use RuntimeException;
use Throwable;

class FawryException extends RuntimeException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
