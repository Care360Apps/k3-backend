<?php

declare(strict_types=1);

require_once __DIR__.'/../app/Services/CheckoutAttemptBinding.php';
require_once __DIR__.'/../app/Services/CheckoutReservationStore.php';

use App\Services\CheckoutReservationStore;

function ensure(bool $ok, string $reason): void
{
    if (! $ok) {
        throw new RuntimeException($reason);
    }
}

function reject(callable $call, string $type): void
{
    try {
        $call();
    } catch (Throwable $error) {
        ensure($error instanceof $type, 'Wrong exception: '.$error::class);
        return;
    }
    throw new RuntimeException('Expected the invalid operation to be rejected.');
}

function connect(string $path): PDO
{
    $pdo = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    return $pdo;
}

/** Run against independent connections after all children have forked. */
function race(string $dir, string $key, callable $action): array
{
    $pids = [];
    for ($i = 0; $i < 6; $i++) {
        $pid = pcntl_fork();
        ensure($pid >= 0, 'Cannot fork.');
        if ($pid === 0) {
            try {
                $deadline = microtime(true) + 8;
                while (! is_file($dir.'/'.$key.'.go')) {
                    clearstatcache(true, $dir.'/'.$key.'.go');
                    if (microtime(true) >= $deadline) {
                        exit(2);
                    }
                    usleep(1000);
                }
                $output = json_encode($action(), JSON_THROW_ON_ERROR);
                exit(file_put_contents($dir.'/'.$key.'.'.$i, $output) === false ? 3 : 0);
            } catch (Throwable $error) {
                fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL);
                exit(1);
            }
        }
        $pids[] = $pid;
    }
    touch($dir.'/'.$key.'.go');
    $results = [];
    foreach ($pids as $i => $pid) {
        pcntl_waitpid($pid, $status);
        ensure(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0, 'Child failed.');
        $results[] = json_decode(file_get_contents($dir.'/'.$key.'.'.$i), true, 512, JSON_THROW_ON_ERROR);
    }
    return $results;
}

ensure(in_array('sqlite', PDO::getAvailableDrivers(), true) && function_exists('pcntl_fork'), 'This test requires PDO SQLite and pcntl.');
$dir = sys_get_temp_dir().'/c360-reservation-'.bin2hex(random_bytes(12));
ensure(mkdir($dir, 0700), 'Unable to create isolated test directory.');
try {
    $path = $dir.'/checkout.sqlite';
    $initial = connect($path);
    $initial->exec(file_get_contents(__DIR__.'/checkout_reservations_sqlite.sql'));
    unset($initial);
    $order = 'c360-order-'.str_repeat('a', 32);
    $other = 'c360-order-'.str_repeat('b', 32);
    $reserved = race($dir, 'reserve', fn () => (new CheckoutReservationStore(connect($path)))->reserve($order, 42, 'paystack', 10000, 'NGN'));
    ensure(count(array_filter($reserved, fn ($result) => $result['mayStart'])) === 1, 'More than one racing attempt could start.');
    ensure(count(array_unique(array_column($reserved, 'reference'))) === 1, 'Retries got different references.');
    $reference = $reserved[0]['reference'];

    $confirmed = race($dir, 'confirm', fn () => (new CheckoutReservationStore(connect($path)))->recordVerifiedSettlement($order, 42, 'paystack', $reference, 10000, 'NGN', 'settled', 'processor-receipt-1'));
    ensure(count(array_filter($confirmed, fn ($result) => $result === true)) === 1, 'Receipt was observed first more than once.');

    $pdo = connect($path);
    $store = new CheckoutReservationStore($pdo);
    $second = $store->reserve($other, 43, 'paystack', 10000, 'NGN');
    reject(fn () => $store->reserve($order, 43, 'paystack', 10000, 'NGN'), DomainException::class);
    reject(fn () => $store->reserve($order, 42, 'checkoutpay', 10000, 'NGN'), DomainException::class);
    reject(fn () => $store->recordVerifiedSettlement($order, 43, 'paystack', $reference, 10000, 'NGN', 'settled', 'processor-receipt-1'), DomainException::class);
    reject(fn () => $store->recordVerifiedSettlement($other, 43, 'paystack', $second['reference'], 10000, 'NGN', 'pending', 'processor-receipt-2'), DomainException::class);
    reject(fn () => $store->recordVerifiedSettlement($other, 43, 'paystack', $second['reference'], 9999, 'NGN', 'settled', 'processor-receipt-2'), DomainException::class);
    reject(fn () => $store->recordVerifiedSettlement($other, 43, 'paystack', $second['reference'], 10000, 'NGN', 'settled', 'processor-receipt-1'), DomainException::class);
    reject(fn () => $store->recordVerifiedSettlement($order, 42, 'paystack', $reference, 10000, 'NGN', 'settled', 'other-receipt'), DomainException::class);
    ensure($store->recordVerifiedSettlement($other, 43, 'paystack', $second['reference'], 10000, 'NGN', 'settled', 'processor-receipt-2'), 'Conflicting confirmation affected the valid receipt.');
    $pdo->beginTransaction();
    reject(fn () => $store->reserve($order, 42, 'paystack', 10000, 'NGN'), LogicException::class);
    $pdo->rollBack();
    echo "SQLite concurrency: 6 reservations, 1 permitted start; 6 confirmations, 1 first receipt. Replay and mismatches checked.\n";
} finally {
    foreach (glob($dir.'/*') as $file) {
        unlink($file);
    }
    rmdir($dir);
}
