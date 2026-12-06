<?php

declare(strict_types=1);

require_once __DIR__.'/../app/Services/CheckoutAttemptBinding.php';

use App\Services\CheckoutAttemptBinding;

function checkCheckout(bool $condition): void
{
    if (! $condition) {
        throw new RuntimeException('Checkout boundary contract failed.');
    }
}

function rejectCheckout(callable $operation, string $class): void
{
    try {
        $operation();
    } catch (Throwable $error) {
        checkCheckout($error instanceof $class);

        return;
    }
    throw new RuntimeException('Expected checkout binding to reject input.');
}

$order = 'c360-order-'.str_repeat('a', 32);
$otherOrder = 'c360-order-'.str_repeat('b', 32);
$reference = 'c360-checkout-'.str_repeat('c', 32);
$otherReference = 'c360-checkout-'.str_repeat('d', 32);
$attempt = new CheckoutAttemptBinding($order, $reference, 42, 'paystack', 129999, 'NGN');
$attempt->assertSettled('paystack', $reference, 129999, 'NGN', 'settled');
checkCheckout($attempt->referenceForRetry($order, 42, 'paystack', 129999, 'NGN') === $reference);
checkCheckout($attempt->referenceForRetry($order, 42, 'paystack', 129999, 'NGN') === $reference);

foreach ([
    [$otherOrder, 42, 'paystack', 129999, 'NGN'],
    [$order, 43, 'paystack', 129999, 'NGN'],
    [$order, 42, 'alternate', 129999, 'NGN'],
    [$order, 42, 'paystack', 130000, 'NGN'],
    [$order, 42, 'paystack', 129999, 'USD'],
] as $invalidRetry) {
    rejectCheckout(fn () => $attempt->referenceForRetry(...$invalidRetry), DomainException::class);
}

foreach ([
    ['alternate', $reference, 129999, 'NGN', 'settled'],
    ['paystack', $otherReference, 129999, 'NGN', 'settled'],
    ['paystack', $reference, 129998, 'NGN', 'settled'],
    ['paystack', $reference, 129999, 'USD', 'settled'],
    ['paystack', $reference, 129999, 'NGN', 'pending'],
    ['paystack', $reference, 129999, 'NGN', 'failed'],
    ['paystack', $reference, 129999, 'NGN', 'reversed'],
] as $invalidReceipt) {
    rejectCheckout(fn () => $attempt->assertSettled(...$invalidReceipt), DomainException::class);
}

rejectCheckout(fn () => new CheckoutAttemptBinding('customer-ref', $reference, 42, 'paystack', 100, 'NGN'), InvalidArgumentException::class);
rejectCheckout(fn () => new CheckoutAttemptBinding($order, $order, 42, 'paystack', 100, 'NGN'), InvalidArgumentException::class);
rejectCheckout(fn () => new CheckoutAttemptBinding($order, $reference, 42, 'paystack', 0, 'NGN'), InvalidArgumentException::class);
rejectCheckout(fn () => new CheckoutAttemptBinding($order, $reference, 42, 'paystack', 100, 'ngn'), InvalidArgumentException::class);

echo "Care360 checkout binding contract passed.\n";
