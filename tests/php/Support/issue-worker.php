<?php

/**
 * One of several parallel processes of PdoOutboxStoreTest: allocates ordinals from a shared sequence and prints them.
 * Arguments: DSN, table prefix, number of requests. Credentials come from the environment, as in the test.
 */

declare(strict_types=1);

use MonteFiskal\Outbox\PdoOutboxStore;
use MonteFiskal\Outbox\StoredRequest;
use MonteFiskal\Transport\FiscalOperation;

require __DIR__ . '/../../../vendor/autoload.php';

[, $dsn, $prefix, $count] = $argv;
$pdo = new PDO($dsn, getenv('MONTEFISKAL_TEST_PDO_USER') ?: null, getenv('MONTEFISKAL_TEST_PDO_PASSWORD') ?: null);
$store = new PdoOutboxStore($pdo, $prefix);
for ($i = 0; $i < (int) $count; $i++) {
    $request = $store->issue('parallel', static fn (int $ordinal): StoredRequest => new StoredRequest(
        bin2hex(random_bytes(16)),
        FiscalOperation::RegisterInvoice,
        '<Invoice/>',
        new DateTimeImmutable(),
    ));
    echo $request->ordinal, "\n";
}
