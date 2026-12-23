<?php

declare(strict_types=1);

namespace MonteFiskal\WooCommerce\Storage;

use MonteFiskal\Outbox\StoredRequest;

defined('ABSPATH') || exit;

/** Another process issued the same document of the same order first; no ordinal was used (BR-N5). */
final class AlreadyIssued extends \RuntimeException
{
    public function __construct(public readonly StoredRequest $existing)
    {
        parent::__construct('MonteFiskal: this document was already issued as ' . ($existing->invoiceNumber ?? $existing->id) . '.');
    }
}
