<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry;

use AhmedGamal\Fawry\Enums\Environment;
use AhmedGamal\Fawry\Enums\Language;
use AhmedGamal\Fawry\Exceptions\ConfigurationException;

final readonly class FawryConfig
{
    public Environment $environment;

    public Language $language;

    public string $baseUrl;

    /** @param array<string, mixed> $config */
    public function __construct(private array $config)
    {
        $environment = is_string($config['environment'] ?? null)
            ? Environment::tryFrom($config['environment'])
            : null;
        if ($environment === null) {
            throw new ConfigurationException('Fawry environment must be sandbox or production.');
        }
        $this->environment = $environment;

        $language = is_string($config['language'] ?? null)
            ? Language::tryFrom($config['language'])
            : null;
        if ($language === null) {
            throw new ConfigurationException('Fawry language must be en-gb or ar-eg.');
        }
        $this->language = $language;

        foreach (['merchant_code', 'secure_key'] as $key) {
            if (! is_string($config[$key] ?? null) || trim($config[$key]) === '') {
                throw new ConfigurationException("Fawry {$key} must be configured.");
            }
        }

        if (($config['currency'] ?? null) !== 'EGP') {
            throw new ConfigurationException('Fawry currency must be EGP.');
        }

        foreach (['timeout' => 1, 'connect_timeout' => 1] as $key => $minimum) {
            if (! is_int($config[$key] ?? null) || $config[$key] < $minimum) {
                throw new ConfigurationException("Fawry {$key} must be an integer >= {$minimum}.");
            }
        }

        $defaultUrl = match ($environment) {
            Environment::Sandbox => 'https://atfawry.fawrystaging.com',
            Environment::Production => 'https://www.atfawry.com',
        };
        $override = $config['base_url'] ?? null;
        $url = $override === null || $override === '' ? $defaultUrl : $override;
        $parts = is_string($url) ? parse_url($url) : false;
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || ! in_array($parts['path'] ?? '', ['', '/'], true)
            || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            throw new ConfigurationException('Fawry base_url must be a valid HTTPS origin without credentials, path, query or fragment.');
        }

        $this->baseUrl = rtrim($url, '/');
    }

    public function merchantCode(): string
    {
        return $this->config['merchant_code'];
    }

    public function secureKey(): string
    {
        return $this->config['secure_key'];
    }

    public function currency(): string
    {
        return $this->config['currency'];
    }

    public function language(): Language
    {
        return $this->language;
    }

    public function timeout(): int
    {
        return $this->config['timeout'];
    }

    public function connectTimeout(): int
    {
        return $this->config['connect_timeout'];
    }
}
