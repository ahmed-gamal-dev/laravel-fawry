<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Tests;

use AhmedGamal\Fawry\Fawry;
use AhmedGamal\Fawry\FawryServiceProvider;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected const BASE_URL = 'https://atfawry.fawrystaging.com';

    protected function getPackageProviders($app): array
    {
        return [FawryServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('fawry', [
            'environment' => 'sandbox',
            'merchant_code' => 'M123',
            'secure_key' => 'secret-key',
            'currency' => 'EGP',
            'language' => 'en-gb',
            'timeout' => 15,
            'connect_timeout' => 5,
            'base_url' => null,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function fawry(): Fawry
    {
        return $this->app->make(Fawry::class);
    }

    /** @return array<string, mixed> */
    protected function paymentPayload(string $status = 'NEW'): array
    {
        return [
            'referenceNumber' => 'FWRY-123',
            'merchantRefNumber' => 'merchant-ref-1',
            'orderAmount' => 12.34,
            'paymentAmount' => 13.00,
            'paymentMethod' => 'PayAtFawry',
            'orderStatus' => $status,
            'statusCode' => 200,
            'statusDescription' => 'Operation done successfully',
        ];
    }
}
