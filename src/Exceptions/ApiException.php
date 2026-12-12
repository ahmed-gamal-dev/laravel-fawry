<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Exceptions;

final class ApiException extends FawryException
{
    public function __construct(
        string $message,
        public readonly ?int $providerStatusCode = null,
        public readonly ?string $providerStatusDescription = null,
    ) {
        parent::__construct($message);
    }
}
