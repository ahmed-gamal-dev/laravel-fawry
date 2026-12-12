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
use AhmedGamal\Fawry\Data\VerifiedNotification;
use AhmedGamal\Fawry\Enums\OrderStatus;
use AhmedGamal\Fawry\Events\NotificationVerified;
use AhmedGamal\Fawry\Events\PaymentExpired;
use AhmedGamal\Fawry\Events\PaymentFailed;
use AhmedGamal\Fawry\Events\PaymentPaid;
use AhmedGamal\Fawry\Events\PaymentRefunded;
use AhmedGamal\Fawry\Notifications\NotificationVerifier;
use Illuminate\Contracts\Events\Dispatcher;

final class Fawry
{
    public function __construct(
        private readonly FawryClient $client,
        private readonly NotificationVerifier $notifications,
        private readonly Dispatcher $events,
    ) {}

    public function createCharge(ChargeRequest $request): ChargeResponse
    {
        return $this->client->createCharge($request);
    }

    public function chargeSavedCardToken(ChargeRequest $request): ChargeResponse
    {
        return $this->client->chargeSavedCardToken($request);
    }

    public function chargeSavedCardToken3ds(ChargeRequest $request, string $returnUrl): ChargeResponse
    {
        return $this->client->chargeSavedCardToken3ds($request, $returnUrl);
    }

    public function getPaymentStatus(string $merchantRefNumber): PaymentStatus
    {
        return $this->client->getPaymentStatus($merchantRefNumber);
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        return $this->client->refund($request);
    }

    public function cancelUnpaidOrder(CancelRequest $request): CancelResponse
    {
        return $this->client->cancelUnpaidOrder($request);
    }

    /** @return list<CardToken> */
    public function listCardTokens(string $customerProfileId): array
    {
        return $this->client->listCardTokens($customerProfileId);
    }

    public function deleteCardToken(string $customerProfileId, CardToken $cardToken): CardTokenResponse
    {
        return $this->client->deleteCardToken($customerProfileId, $cardToken);
    }

    /** @param array<string, string|list<string>> $headers */
    public function handleNotification(string $rawBody, array $headers): VerifiedNotification
    {
        $notification = $this->notifications->verify($rawBody, $headers);

        $this->events->dispatch(new NotificationVerified($notification));
        match ($notification->orderStatus) {
            OrderStatus::Paid => $this->events->dispatch(new PaymentPaid($notification)),
            OrderStatus::Failed => $this->events->dispatch(new PaymentFailed($notification)),
            OrderStatus::Expired => $this->events->dispatch(new PaymentExpired($notification)),
            OrderStatus::Refunded, OrderStatus::PartiallyRefunded => $this->events->dispatch(new PaymentRefunded($notification)),
            default => null,
        };

        return $notification;
    }
}
