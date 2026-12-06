<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use LogicException;
use PDO;
use PDOException;

/**
 * Unwired checkout draft. Operates only on the new reservation table.
 * Does not call processors, change an order, fulfill it, or post wallet credits.
 * The caller must resolve the canonical order, account and price on the server.
 */
final class CheckoutReservationStore
{
    public function __construct(private readonly PDO $db)
    {
        if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new LogicException('Checkout requires exception-mode PDO.');
        }
    }

    /**
     * Only the writer of a fresh reservation may start the external payment.
     * Subsequent calls may only retrieve or reconcile that reserved attempt.
     *
     * @return array{reference: string, mayStart: bool}
     */
    public function reserve(string $order, int $owner, string $processor, int $amountMinor, string $currency): array
    {
        $this->requireAutocommit();
        $reference = 'c360-checkout-'.bin2hex(random_bytes(16));
        new CheckoutAttemptBinding($order, $reference, $owner, $processor, $amountMinor, $currency);

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO care360_checkout_reservations
                 (order_reference, attempt_reference, owner_id, processor, amount_minor, currency)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$order, $reference, $owner, $processor, $amountMinor, $currency]);

            return ['reference' => $reference, 'mayStart' => true];
        } catch (PDOException $error) {
            if ($error->getCode() !== '23000') {
                throw $error;
            }
            $existing = $this->find($order);
            if ($existing === null) {
                throw $error;
            }

            return [
                'reference' => $this->binding($existing)->referenceForRetry($order, $owner, $processor, $amountMinor, $currency),
                'mayStart' => false,
            ];
        }
    }

    /**
     * Record an independently verified provider receipt, never a webhook or client claim.
     * True is a first observation, not authorization to fulfill or change a balance.
     */
    public function recordVerifiedSettlement(
        string $order,
        int $owner,
        string $processor,
        string $attempt,
        int $amountMinor,
        string $currency,
        string $status,
        string $receipt,
    ): bool {
        $this->requireAutocommit();
        if (preg_match('/^[A-Za-z0-9._=-]{1,128}$/D', $receipt) !== 1) {
            throw new DomainException('Invalid provider receipt identifier.');
        }
        $existing = $this->find($order);
        if ($existing === null || (int) $existing['owner_id'] !== $owner) {
            throw new DomainException('Checkout attempt not available.');
        }
        $this->binding($existing)->assertSettled($processor, $attempt, $amountMinor, $currency, $status);

        try {
            $stmt = $this->db->prepare(
                'UPDATE care360_checkout_reservations SET receipt_reference = ?
                 WHERE order_reference = ? AND owner_id = ? AND attempt_reference = ? AND receipt_reference IS NULL'
            );
            $stmt->execute([$receipt, $order, $owner, $attempt]);
        } catch (PDOException $error) {
            if ($error->getCode() !== '23000') {
                throw $error;
            }
            throw new DomainException('Provider receipt is already associated with another attempt.', 0, $error);
        }
        if ($stmt->rowCount() === 1) {
            return true;
        }
        if (($this->find($order)['receipt_reference'] ?? null) === $receipt) {
            return false;
        }
        throw new DomainException('Checkout attempt already has a different receipt.');
    }

    private function requireAutocommit(): void
    {
        if ($this->db->inTransaction()) {
            throw new LogicException('Do not return a checkout reservation before it is committed.');
        }
    }

    /** @return array<string, mixed>|null */
    private function find(string $order): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM care360_checkout_reservations WHERE order_reference = ?');
        $stmt->execute([$order]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $row */
    private function binding(array $row): CheckoutAttemptBinding
    {
        return new CheckoutAttemptBinding(
            $row['order_reference'],
            $row['attempt_reference'],
            (int) $row['owner_id'],
            $row['processor'],
            (int) $row['amount_minor'],
            $row['currency'],
        );
    }
}
