<?php

declare(strict_types=1);

namespace MonteFiskal\Tests;

use DateTimeImmutable;
use MonteFiskal\CorrectionRequest;
use MonteFiskal\FiscalClient;
use MonteFiskal\Model\InvoiceState;
use MonteFiskal\Outbox\PdoOutboxStore;
use MonteFiskal\Security\StaticCertificateProvider;
use MonteFiskal\Testing\FakeEfiEndpoint;
use MonteFiskal\Testing\FrozenClock;
use MonteFiskal\Testing\TestCertificateFactory;
use PDO;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * The durable PDO store: ordinals, optimistic concurrency, queries, and a full client round trip.
 * Runs on an SQLite file, or on the server named by MONTEFISKAL_TEST_PDO_DSN, _USER and _PASSWORD (a throw-away
 * MySQL, MariaDB or PostgreSQL database: the tables with the test prefix are dropped before and after each test).
 */
#[RequiresPhpExtension('pdo_sqlite')]
final class PdoOutboxStoreTest extends TestCase
{
    private const string PREFIX = 'montefiskal_test_';
    private const int WORKERS = 4;
    private const int PER_WORKER = 10;

    private string $file;
    private string $dsn;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'mf-pdo-') ?: self::fail('no temp file');
        $this->dsn = getenv('MONTEFISKAL_TEST_PDO_DSN') ?: 'sqlite:' . $this->file;
        $this->dropTables();
    }

    protected function tearDown(): void
    {
        $this->dropTables();
        @unlink($this->file);
    }

    private function dropTables(): void
    {
        $pdo = $this->connect();
        foreach (['requests', 'sequences'] as $table) {
            $pdo->exec('DROP TABLE IF EXISTS ' . self::PREFIX . $table);
        }
    }

    private function connect(): PDO
    {
        return new PDO($this->dsn, getenv('MONTEFISKAL_TEST_PDO_USER') ?: null, getenv('MONTEFISKAL_TEST_PDO_PASSWORD') ?: null);
    }

    private function store(): PdoOutboxStore
    {
        $store = new PdoOutboxStore($this->connect(), self::PREFIX);
        $store->createSchema();
        return $store;
    }

    /** @return array{0: FiscalClient, 1: PdoOutboxStore} */
    private function client(): array
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-11-13T09:15:30Z'));
        $store = $this->store();
        return [new FiscalClient(ClientTest::profile(), new StaticCertificateProvider(TestCertificateFactory::create()), new FakeEfiEndpoint($clock), $store, null, $clock), $store];
    }

    public function testOrdinalsAreGapFreeAndSurviveANewConnection_BR_N5(): void
    {
        [$client] = $this->client();
        $first = $client->issueInvoice(ClientTest::cardDraft());
        [$again] = [new FiscalClient(ClientTest::profile(), new StaticCertificateProvider(TestCertificateFactory::create()), new FakeEfiEndpoint(), $this->store())];
        $second = $again->issueInvoice(ClientTest::cardDraft());
        self::assertSame(1, $first->ordinal);
        self::assertSame(2, $second->ordinal);
    }

    public function testParallelProcessesGetGapFreeOrdinals_BR_N5(): void
    {
        $store = $this->store();
        $workers = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $pipes = [];
            $process = proc_open(
                [PHP_BINARY, __DIR__ . '/Support/issue-worker.php', $this->dsn, self::PREFIX, (string) self::PER_WORKER],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            self::assertIsResource($process);
            $workers[] = [$process, $pipes];
        }
        $ordinals = [];
        foreach ($workers as [$process, $pipes]) {
            $output = (string) stream_get_contents($pipes[1]);
            $errors = (string) stream_get_contents($pipes[2]);
            self::assertSame(0, proc_close($process), $output . $errors);
            $ordinals = [...$ordinals, ...array_map(intval(...), explode("\n", trim($output)))];
        }
        sort($ordinals);
        $total = self::WORKERS * self::PER_WORKER;
        self::assertSame(range(1, $total), $ordinals);
        self::assertCount($total, $store->pending($total + 1));
    }

    public function testFailedBuildConsumesNoOrdinal_BR_N5(): void
    {
        $store = $this->store();
        try {
            $store->issue('sequence', static fn (int $ordinal): never => throw new \DomainException('draft refused'));
            self::fail('the build error must reach the caller');
        } catch (\DomainException) {
            [$client] = $this->client();
            self::assertSame(1, $client->issueInvoice(ClientTest::cardDraft())->ordinal);
        }
        self::assertCount(1, $store->pending(10));
    }

    public function testCreateSchemaIsIdempotent(): void
    {
        $this->store();
        $this->store();
        $this->addToAssertionCount(1);
    }

    public function testSendStoresJikrAndFindsByIic_BR_J1(): void
    {
        [$client, $store] = $this->client();
        $issued = $client->issueInvoice(ClientTest::cardDraft());
        $sent = $client->send($issued->id);
        self::assertSame(InvoiceState::Fiscalized, $sent->state);
        $stored = $store->findByIic(strtolower($issued->iic));
        self::assertNotNull($stored);
        self::assertSame($sent->fic, $stored->result);
        self::assertSame([], array_values(array_filter($store->pending(10), static fn ($r): bool => $r->id === $issued->id)));
    }

    public function testStaleUpdateIsRefused(): void
    {
        [$client, $store] = $this->client();
        $issued = $client->issueInvoice(ClientTest::cardDraft());
        $a = $store->get($issued->id);
        self::assertNotNull($a);
        $store->update($a->with(state: InvoiceState::Pending));
        $this->expectException(\RuntimeException::class);
        $store->update($a->with(state: InvoiceState::Pending));
    }

    public function testCorrectiveWaitsForOriginalAndListReturnsBoth_BR_C3(): void
    {
        [$client, $store] = $this->client();
        $original = $client->issueInvoice(ClientTest::cardDraft());
        $client->send($original->id);
        $corrective = $client->issueCorrective(new CorrectionRequest($original->id));
        self::assertSame(InvoiceState::Fiscalized, $client->send($corrective->id)->state);
        $all = $store->list(new DateTimeImmutable('2026-11-13T00:00:00Z'), new DateTimeImmutable('2026-11-14T00:00:00Z'));
        self::assertContains($original->id, array_map(static fn ($r): string => $r->id, $all));
        self::assertContains($corrective->id, array_map(static fn ($r): string => $r->id, $all));
    }

    public function testRejectsUnsafeTablePrefix(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new PdoOutboxStore(new PDO('sqlite::memory:'), 'x; DROP TABLE y');
    }
}
