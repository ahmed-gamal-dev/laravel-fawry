<?php

declare(strict_types=1);

namespace AhmedGamal\Fawry;

use AhmedGamal\Fawry\Data\CancelRequest;
use AhmedGamal\Fawry\Data\CancelResponse;
use AhmedGamal\Fawry\Data\CardToken;
use AhmedGamal\Fawry\Data\CardTokenResponse;
use AhmedGamal\Fawry\Data\ChargeRequest;
use AhmedGamal\Fawry\Data\ChargeResponse;
use AhmedGamal\Fawry\Data\PaymentStatus;
use AhmedGamal\Fawry\Data\RefundRequest;
use AhmedGamal\Fawry\Data\RefundResponse;
use AhmedGamal\Fawry\Enums\PaymentMethod;
use AhmedGamal\Fawry\Exceptions\ApiException;
use AhmedGamal\Fawry\Exceptions\FawryException;
use AhmedGamal\Fawry\Exceptions\InvalidResponseException;
use AhmedGamal\Fawry\Signature\Signature;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use JsonException;
use stdClass;

final class FawryClient
{
    private const CHARGE_PATH = '/ECommerceWeb/Fawry/payments/charge';

    public function __construct(
        private readonly Factory $http,
        private readonly FawryConfig $config,
    ) {}

    public function createCharge(ChargeRequest $request): ChargeResponse
    {
        if ($request->paymentMethod === PaymentMethod::Card) {
            throw new FawryException('Use chargeSavedCardToken() or chargeSavedCardToken3ds() for direct card charges.');
        }

        $signature = $this->signature()->charge($request, $this->config->merchantCode());
        $payload = $request->toArray($this->config, $signature);
        $data = $this->request('POST', self::CHARGE_PATH, $payload);

        return ChargeResponse::fromArray($data);
    }

    public function chargeSavedCardToken(ChargeRequest $request): ChargeResponse
    {
        $this->assertSavedCardRequest($request);
        $signature = $this->signature()->savedCardCharge($request, $this->config->merchantCode());
        $payload = $request->toSavedCardArray($this->config, $signature);
        $data = $this->request('POST', self::CHARGE_PATH, $payload);

        return ChargeResponse::fromArray($data);
    }

    public function chargeSavedCardToken3ds(ChargeRequest $request, string $returnUrl): ChargeResponse
    {
        $this->assertSavedCardRequest($request);
        if (trim($returnUrl) === '' || filter_var($returnUrl, FILTER_VALIDATE_URL) === false
            || parse_url($returnUrl, PHP_URL_SCHEME) !== 'https') {
            throw new FawryException('A direct 3DS charge requires an absolute HTTPS return URL.');
        }

        $signature = $this->signature()->savedCardCharge3ds(
            $request,
            $this->config->merchantCode(),
            $returnUrl,
        );
        $payload = $request->toSavedCard3dsArray($this->config, $signature, $returnUrl);
        $data = $this->request('POST', self::CHARGE_PATH, $payload);

        return ChargeResponse::fromArray($data);
    }

    public function getPaymentStatus(string $merchantRefNumber): PaymentStatus
    {
        if (trim($merchantRefNumber) === '') {
            throw new FawryException('A merchant reference is required for status inquiry.');
        }

        $data = $this->request('GET', '/ECommerceWeb/Fawry/payments/status/v2', [
            'merchantCode' => $this->config->merchantCode(),
            'merchantRefNumber' => $merchantRefNumber,
            'signature' => $this->signature()->status($this->config->merchantCode(), $merchantRefNumber),
        ]);

        return PaymentStatus::fromArray($data);
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $payload = [
            'merchantCode' => $this->config->merchantCode(),
            'referenceNumber' => $request->referenceNumber,
            'refundAmount' => $request->amount->jsonNumber(),
            'reason' => $request->reason ?? '',
            'signature' => $this->signature()->refund($request, $this->config->merchantCode()),
        ];
        $response = $this->request('POST', '/ECommerceWeb/Fawry/payments/refund', $payload);

        return RefundResponse::fromArray($response);
    }

    public function cancelUnpaidOrder(CancelRequest $request): CancelResponse
    {
        $merchantAccount = $this->config->merchantCode();
        $payload = [
            'merchantAccount' => $merchantAccount,
            'orderRefNo' => $request->orderRefNo,
            'lang' => $request->language->value,
            'signature' => $this->signature()->cancel($request, $merchantAccount),
        ];
        $response = $this->request('POST', '/ECommerceWeb/api/orders/cancel-unpaid-order', $payload);

        return CancelResponse::fromArray($response);
    }

    /** @return list<CardToken> */
    public function listCardTokens(string $customerProfileId): array
    {
        if (trim($customerProfileId) === '') {
            throw new FawryException('A customer profile is required to list saved card tokens.');
        }
        $payload = $this->request('GET', '/ECommerceWeb/Fawry/cards/cardToken', [
            'merchantCode' => $this->config->merchantCode(),
            'customerProfileId' => $customerProfileId,
            'signature' => $this->signature()->listCardTokens($this->config->merchantCode(), $customerProfileId),
        ]);
        $tokens = $payload['customerTokenList'] ?? $payload['cardTokenList'] ?? null;
        if (! is_array($tokens) || ! array_is_list($tokens)) {
            throw new InvalidResponseException('Fawry returned an invalid card-token list.');
        }

        $result = [];
        foreach ($tokens as $item) {
            $token = is_array($item) ? ($item['cardToken'] ?? $item['token'] ?? null) : $item;
            if (! is_string($token) || trim($token) === '') {
                throw new InvalidResponseException('Fawry returned an invalid card-token item.');
            }
            $result[] = new CardToken($token);
        }

        return $result;
    }

    public function deleteCardToken(string $customerProfileId, CardToken $cardToken): CardTokenResponse
    {
        if (trim($customerProfileId) === '') {
            throw new FawryException('A customer profile is required to delete a saved card token.');
        }
        $payload = $this->request('DELETE', '/ECommerceWeb/Fawry/cards/cardToken', [
            'merchantCode' => $this->config->merchantCode(),
            'customerProfileId' => $customerProfileId,
            'cardToken' => $cardToken->token,
            'signature' => $this->signature()->deleteCardToken(
                $this->config->merchantCode(),
                $customerProfileId,
                $cardToken->token,
            ),
        ]);

        return CardTokenResponse::fromArray($payload);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $data): array
    {
        $request = $this->http->acceptJson()
            ->asJson()
            ->timeout($this->config->timeout())
            ->connectTimeout($this->config->connectTimeout())
            ->withOptions(['allow_redirects' => false]);

        try {
            $response = $request->send(
                $method,
                $this->config->baseUrl.$path,
                in_array($method, ['GET', 'DELETE'], true) ? ['query' => $data] : ['json' => $data],
            );
        } catch (ConnectionException) {
            throw new FawryException('The Fawry request could not be completed due to a transport failure.');
        }

        if (! $response->successful()) {
            throw $this->apiException($response, $this->decodeIfObject($response));
        }

        $payload = $this->decode($response);
        $statusCode = $this->providerStatusCode($payload);
        if ($statusCode === null) {
            throw new InvalidResponseException('Fawry returned a response missing its status code.');
        }
        if ($statusCode !== 200) {
            throw new ApiException(
                'Fawry rejected the request.',
                $statusCode,
                $this->providerStatusDescription($payload),
            );
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    private function decode(Response $response): array
    {
        try {
            $decoded = json_decode($response->body(), false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidResponseException('Fawry returned malformed JSON.', $exception);
        }
        if (! $decoded instanceof stdClass) {
            throw new InvalidResponseException('Fawry returned a response that was not a JSON object.');
        }

        return json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function decodeIfObject(Response $response): array
    {
        try {
            $decoded = json_decode($response->body(), false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }
        if (! $decoded instanceof stdClass) {
            return [];
        }

        return json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $payload */
    private function apiException(Response $response, array $payload): ApiException
    {
        return new ApiException(
            'Fawry request failed with HTTP '.$response->status().'.',
            $this->providerStatusCode($payload) ?? $response->status(),
            $this->providerStatusDescription($payload),
        );
    }

    /** @param array<string, mixed> $payload */
    private function providerStatusCode(array $payload): ?int
    {
        $value = $payload['statusCode'] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return null;
    }

    /** @param array<string, mixed> $payload */
    private function providerStatusDescription(array $payload): ?string
    {
        $value = $payload['statusDescription'] ?? null;

        return is_string($value) ? $value : null;
    }

    private function signature(): Signature
    {
        return new Signature($this->config->secureKey());
    }

    private function assertSavedCardRequest(ChargeRequest $request): void
    {
        if ($request->paymentMethod !== PaymentMethod::Card || $request->cardToken === null
            || trim($request->customerProfileId ?? '') === '' || $request->cvv() === null) {
            throw new FawryException('Direct saved-card charges require a card token, customer profile ID and CVV.');
        }
    }
}
