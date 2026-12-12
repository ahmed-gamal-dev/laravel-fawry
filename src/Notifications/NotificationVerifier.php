<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry\Notifications;

use AhmedGamal\Fawry\Data\VerifiedNotification;
use AhmedGamal\Fawry\Exceptions\InvalidSignatureException;
use AhmedGamal\Fawry\FawryConfig;
use AhmedGamal\Fawry\Signature\Signature;
use JsonException;
use stdClass;

final readonly class NotificationVerifier
{
    public function __construct(private FawryConfig $config) {}

    /** @param array<string, string|list<string>> $headers */
    public function verify(string $rawBody, array $headers): VerifiedNotification
    {
        $fields = match ($this->contentType($headers)) {
            'application/x-www-form-urlencoded' => $this->formFields($rawBody),
            'application/json' => $this->jsonFields($rawBody),
            default => throw new InvalidSignatureException('Fawry notification could not be verified.'),
        };

        $notification = Notification::fromFields($fields);
        $expected = (new Signature($this->config->secureKey()))->notification($notification->verified());
        if (! Signature::matches($expected, $notification->messageSignature)) {
            throw new InvalidSignatureException('Fawry notification could not be verified.');
        }

        return $notification->verified();
    }

    /** @param array<string, string|list<string>> $headers */
    private function contentType(array $headers): string
    {
        $contentType = null;
        foreach ($headers as $name => $value) {
            if (strcasecmp($name, 'content-type') !== 0) {
                continue;
            }
            if ($contentType !== null || (is_array($value) && (count($value) !== 1 || ! array_is_list($value)))) {
                throw new InvalidSignatureException('Fawry notification could not be verified.');
            }
            $contentType = is_array($value) ? $value[0] : $value;
            if (! is_string($contentType)) {
                throw new InvalidSignatureException('Fawry notification could not be verified.');
            }
        }

        $mediaType = strtolower(trim(explode(';', $contentType ?? '', 2)[0]));

        return $mediaType;
    }

    /** @return array<string, string> */
    private function formFields(string $body): array
    {
        $fields = [];
        if ($body === '') {
            throw new InvalidSignatureException('Fawry notification could not be verified.');
        }

        foreach (explode('&', $body) as $pair) {
            if ($pair === '' || preg_match('/%(?![0-9a-fA-F]{2})/', $pair) === 1) {
                throw new InvalidSignatureException('Fawry notification could not be verified.');
            }
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $key = urldecode($key);
            if ($key === '' || array_key_exists($key, $fields)) {
                throw new InvalidSignatureException('Fawry notification could not be verified.');
            }
            $fields[$key] = urldecode($value);
        }

        return $fields;
    }

    /** @return array<string, string> */
    private function jsonFields(string $body): array
    {
        try {
            $decoded = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidSignatureException('Fawry notification could not be verified.');
        }
        if (! $decoded instanceof stdClass) {
            throw new InvalidSignatureException('Fawry notification could not be verified.');
        }

        $offset = 0;
        $this->skipWhitespace($body, $offset);
        $this->expect($body, $offset, '{');
        $fields = [];
        $this->skipWhitespace($body, $offset);
        if (($body[$offset] ?? null) === '}') {
            return [];
        }

        while (true) {
            $this->skipWhitespace($body, $offset);
            $key = $this->readJsonString($body, $offset);
            if (array_key_exists($key, $fields)) {
                throw new InvalidSignatureException('Fawry notification could not be verified.');
            }
            $this->skipWhitespace($body, $offset);
            $this->expect($body, $offset, ':');
            $this->skipWhitespace($body, $offset);
            if (($body[$offset] ?? null) === '"') {
                $fields[$key] = $this->readJsonString($body, $offset);
            } else {
                $start = $offset;
                while (isset($body[$offset]) && ! in_array($body[$offset], [',', '}'], true)) {
                    $offset++;
                }
                $value = trim(substr($body, $start, $offset - $start));
                if (! preg_match('/\A-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?\z/D', $value)) {
                    throw new InvalidSignatureException('Fawry notification could not be verified.');
                }
                $fields[$key] = $value;
            }

            $this->skipWhitespace($body, $offset);
            if (($body[$offset] ?? null) === '}') {
                break;
            }
            $this->expect($body, $offset, ',');
        }

        return $fields;
    }

    private function readJsonString(string $body, int &$offset): string
    {
        $start = $offset;
        $this->expect($body, $offset, '"');
        $escaped = false;
        while (isset($body[$offset])) {
            $character = $body[$offset++];
            if ($escaped) {
                $escaped = false;
            } elseif ($character === '\\') {
                $escaped = true;
            } elseif ($character === '"') {
                try {
                    $value = json_decode(substr($body, $start, $offset - $start), false, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    throw new InvalidSignatureException('Fawry notification could not be verified.');
                }
                if (! is_string($value)) {
                    throw new InvalidSignatureException('Fawry notification could not be verified.');
                }

                return $value;
            }
        }

        throw new InvalidSignatureException('Fawry notification could not be verified.');
    }

    private function skipWhitespace(string $body, int &$offset): void
    {
        while (isset($body[$offset]) && str_contains(" \t\r\n", $body[$offset])) {
            $offset++;
        }
    }

    private function expect(string $body, int &$offset, string $character): void
    {
        if (($body[$offset] ?? null) !== $character) {
            throw new InvalidSignatureException('Fawry notification could not be verified.');
        }
        $offset++;
    }
}
