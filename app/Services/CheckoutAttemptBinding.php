<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use InvalidArgumentException;

/**
 * Inert contract for a future Care360-owned checkout coordinator.
 *
 * Hydrate only from a server-created, owner-scoped attempt. This object never
 * creates or settles a payment and does not replace database uniqueness.
 */
final class CheckoutAttemptBinding
{
    /** @param int $amountMinor Server-priced amount in the currency's minor unit. */
    public function __construct(
        private readonly string $orderReference,
        private readonly string $attemptReference,
        private readonly int $ownerId,
        private readonly string $processor,
        private readonly int $amountMinor,
        private readonly string $currency,
    ) {
        if (preg_match('/^c360-order-[a-f0-9]{32}$/D', $orderReference) !== 1
            || preg_match('/^c360-checkout-[a-f0-9]{32}$/D', $attemptReference) !== 1
            || $ownerId <= 0
            || preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $processor) !== 1
            || $amountMinor <= 0
            || preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            throw new InvalidArgumentException('Invalid checkout attempt binding.');
        }
    }

    /** Reuse this exact reference for retries. A mismatch is not a new attempt. */
    public function referenceForRetry(
        string $orderReference,
        int $ownerId,
        string $processor,
        int $amountMinor,
        string $currency,
    ): string {
        if ($this->orderReference !== $orderReference
            || $this->ownerId !== $ownerId
            || $this->processor !== $processor
            || $this->amountMinor !== $amountMinor
            || $this->currency !== $currency) {
            throw new DomainException('Checkout retry does not match the existing attempt.');
        }

        return $this->attemptReference;
    }

    /**
     * Require a server-verified, normalized settled result from the pinned
     * processor. Never pass a browser callback or unsigned webhook here.
     */
    public function assertSettled(
        string $processor,
        string $attemptReference,
        int $amountMinor,
        string $currency,
        string $status,
    ): void {
        if ($status !== 'settled'
            || $this->processor !== $processor
            || $this->attemptReference !== $attemptReference
            || $this->amountMinor !== $amountMinor
            || $this->currency !== $currency) {
            throw new DomainException('Verified settlement does not match the checkout attempt.');
        }
    }
}
