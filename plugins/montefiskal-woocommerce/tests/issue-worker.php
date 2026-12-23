<?php

/**
 * One of several parallel processes of PluginTest: allocates ordinals from a shared sequence in the test site's
 * tables and prints them. Environment: WP_ROOT, as for the test run. Arguments: number of requests, and optionally the
 * first order ID; then request i is the invoice of order "first + i", which every process tries to issue.
 */

declare(strict_types=1);

use MonteFiskal\Outbox\StoredRequest;
use MonteFiskal\Transport\FiscalOperation;
use MonteFiskal\WooCommerce\Storage\AlreadyIssued;
use MonteFiskal\WooCommerce\Storage\WpdbOutboxStore;

$_SERVER['HTTP_HOST'] = 'example.test';
$_SERVER['SERVER_NAME'] = 'example.test';
$_SERVER['REQUEST_URI'] = '/';
define('WP_USE_THEMES', false);
require getenv('WP_ROOT') . '/wp-load.php';

$store = new WpdbOutboxStore();
for ($i = 0; $i < (int) $argv[1]; $i++) {
    if (isset($argv[2])) {
        $store->setContext((int) $argv[2] + $i, 'invoice');
    }
    try {
        $request = $store->issue('parallel', static fn (int $ordinal): StoredRequest => new StoredRequest(
            wp_generate_uuid4(),
            FiscalOperation::RegisterInvoice,
            '<Invoice/>',
            new DateTimeImmutable(),
        ));
    } catch (AlreadyIssued $e) {
        echo "\nexisting:", $e->existing->ordinal, "\n";
        continue;
    }
    echo "\nordinal:", $request->ordinal, "\n";
}
