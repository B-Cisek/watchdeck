<?php

declare(strict_types=1);

namespace App\Tests\Logs\Controller;

use App\Catalog\Entity\Service;
use App\Logs\Entity\LogLine;
use App\Logs\Entity\LogSource;
use App\Logs\Enum\LogStream;
use App\Logs\Event\LogLinesIngested;
use App\Logs\LogTopic;
use App\Logs\Security\IngestToken;
use App\Tests\ApiTestCase;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Events use the field names of Vector's docker_logs source, as the generated config sends them.
 * They are written from Vector's docs, not captured from a real request.
 *
 * @internal
 *
 * @coversNothing
 */
final class IngestLogsControllerTest extends ApiTestCase
{
    private const string DOCKER_ID = 'a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2';

    private LogSource $source;
    private IngestToken $token;

    protected function setUp(): void
    {
        parent::setUp();

        $service = new Service(Uuid::v7(), 'shop');
        $this->token = IngestToken::generate();
        $this->source = new LogSource(Uuid::v7(), $service, 'shop', $this->token->hash());
        $this->persist($service, $this->source);
    }

    public function test_stores_lines_sent_with_the_source_token(): void
    {
        $this->send(
            self::event('GET / 200', timestamp: '2026-11-26T10:00:00.123456789Z'),
            self::event('PHP Warning: x', stream: 'stderr', timestamp: '2026-11-26T10:00:01.5Z'),
        );

        self::assertResponseIsSuccessful();
        self::assertSame(['received' => 2, 'stored' => 2], $this->json());

        $lines = $this->lines();
        self::assertCount(2, $lines);
        self::assertSame('GET / 200', $lines[0]->getMessage());
        self::assertSame(LogStream::STDOUT, $lines[0]->getStream());
        self::assertSame(self::DOCKER_ID, $lines[0]->getDockerId());
        // Kept to the microsecond, the most PHP holds.
        self::assertSame('2026-11-26 10:00:00.123456', $lines[0]->getLoggedAt()->format('Y-m-d H:i:s.u'));
        self::assertSame(LogStream::STDERR, $lines[1]->getStream());
    }

    public function test_moves_last_log_at_of_the_source_forward(): void
    {
        $this->send(self::event('later', timestamp: '2026-11-26T10:00:05Z'), self::event('earlier', timestamp: '2026-11-26T10:00:01Z'));
        $this->send(self::event('late batch', timestamp: '2026-11-26T09:00:00Z'));

        $this->entityManager->clear();
        $source = $this->entityManager->find(LogSource::class, $this->source->getId());
        self::assertSame('2026-11-26 10:00:05', $source?->getLastLogAt()?->format('Y-m-d H:i:s'));
    }

    public function test_ignores_a_batch_sent_again(): void
    {
        $batch = [self::event('one'), self::event('two', timestamp: '2026-11-26T10:00:00.000000002Z')];

        $this->send(...$batch);
        $this->send(...$batch);

        self::assertResponseIsSuccessful();
        self::assertSame(['received' => 2, 'stored' => 0], $this->json());
        self::assertCount(2, $this->lines());
    }

    public function test_keeps_identical_lines_that_differ_in_nanoseconds(): void
    {
        $this->send(
            self::event('tick', timestamp: '2026-11-26T10:00:00.000000001Z'),
            self::event('tick', timestamp: '2026-11-26T10:00:00.000000002Z'),
        );

        self::assertCount(2, $this->lines());
    }

    public function test_skips_bad_events_and_keeps_the_rest(): void
    {
        $this->send(
            self::event('good'),
            json_encode(['container_name' => 'shop', 'message' => 'no id, stream or time'], \JSON_THROW_ON_ERROR),
            self::event('bad stream', stream: 'stdin'),
            self::event('bad time', timestamp: 'yesterday'),
            '{not json',
            '"a string, not an object"',
        );

        self::assertResponseIsSuccessful();
        self::assertSame(['received' => 1, 'stored' => 1], $this->json());
        self::assertSame(['good'], array_map(static fn (LogLine $l) => $l->getMessage(), $this->lines()));
    }

    public function test_skips_events_of_another_container(): void
    {
        $this->send(self::event('mine'), self::event('not mine', container: 'shop-db'));

        self::assertSame(['mine'], array_map(static fn (LogLine $l) => $l->getMessage(), $this->lines()));
    }

    public function test_removes_nul_bytes_which_postgresql_rejects(): void
    {
        $this->send(self::event("bin\0ary"));

        self::assertResponseIsSuccessful();
        self::assertSame('binary', $this->lines()[0]->getMessage());
    }

    public function test_accepts_a_json_array_too(): void
    {
        $this->client->request('POST', '/api/ingest/logs', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$this->token->value], content: '['.self::event('one').','.self::event('two', timestamp: '2026-11-26T10:00:01Z').']');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->lines());
    }

    public function test_empty_body_stores_nothing(): void
    {
        $this->send();

        self::assertResponseIsSuccessful();
        self::assertSame(['received' => 0, 'stored' => 0], $this->json());
    }

    public function test_rejects_body_with_no_readable_line(): void
    {
        $this->send('{not json', 'nor this');

        self::assertResponseStatusCodeSame(400);
        self::assertCount(0, $this->lines());
    }

    public function test_rejects_batch_without_token(): void
    {
        $this->client->request('POST', '/api/ingest/logs', server: ['CONTENT_TYPE' => 'application/x-ndjson'], content: self::event('anonymous'));

        self::assertResponseStatusCodeSame(401);
        self::assertCount(0, $this->lines());
    }

    public function test_rejects_batch_with_unknown_token(): void
    {
        $this->sendWith(IngestToken::generate()->value, self::event('forged'));

        self::assertResponseStatusCodeSame(401);
        self::assertCount(0, $this->lines());
    }

    public function test_rejects_batch_with_malformed_token(): void
    {
        $this->sendWith('forged', self::event('forged'));

        self::assertResponseStatusCodeSame(401);
        self::assertCount(0, $this->lines());
    }

    public function test_token_writes_to_its_own_source_only(): void
    {
        $other = new LogSource(Uuid::v7(), $this->source->getService(), 'shop-db', IngestToken::generate()->hash());
        $this->persist($other);

        // An event of shop-db sent with the token of shop is skipped, not stored under shop-db.
        $this->send(self::event('mine'), self::event('not mine', container: 'shop-db'));

        $lines = $this->lines();
        self::assertSame(['mine'], array_map(static fn (LogLine $l) => $l->getMessage(), $lines));
        self::assertSame($this->source->getId()->toRfc4122(), $lines[0]->getLogSource()->getId()->toRfc4122());
    }

    public function test_publishes_the_stored_lines_to_the_mercure_topic_of_the_source(): void
    {
        $this->send(
            self::event('GET / 200', timestamp: '2026-11-26T10:00:00.123456789Z'),
            self::event('PHP Warning: x', stream: 'stderr', timestamp: '2026-11-26T10:00:01Z'),
        );

        $updates = $this->publishedUpdates();
        self::assertCount(1, $updates, 'One update per batch, not per line.');
        self::assertSame([LogTopic::of($this->source)], $updates[0]->getTopics());
        self::assertTrue($updates[0]->isPrivate());

        $lines = json_decode($updates[0]->getData(), true, flags: \JSON_THROW_ON_ERROR);
        $stored = $this->lines();
        // The same shape the logs endpoint returns, so the browser merges both by id.
        self::assertSame([
            [
                'id' => $stored[0]->getId(),
                'sourceId' => $this->source->getId()->toRfc4122(),
                'container' => 'shop',
                'loggedAt' => '2026-11-26T10:00:00+00:00',
                'stream' => 'stdout',
                'message' => 'GET / 200',
            ],
            [
                'id' => $stored[1]->getId(),
                'sourceId' => $this->source->getId()->toRfc4122(),
                'container' => 'shop',
                'loggedAt' => '2026-11-26T10:00:01+00:00',
                'stream' => 'stderr',
                'message' => 'PHP Warning: x',
            ],
        ], $lines);
    }

    public function test_publishes_only_the_lines_not_stored_before(): void
    {
        // The in-memory transport is reset with the services on every request, so each batch is checked on its own.
        $this->send(self::event('one'));
        $this->send(self::event('one'), self::event('two', timestamp: '2026-11-26T10:00:01Z'));
        $updates = $this->publishedUpdates();
        self::assertCount(1, $updates);
        self::assertSame(['two'], array_column(json_decode($updates[0]->getData(), true, flags: \JSON_THROW_ON_ERROR), 'message'));

        $this->send(self::event('one'), self::event('two', timestamp: '2026-11-26T10:00:01Z'));
        self::assertSame([], $this->publishedUpdates(), 'A batch sent again in full publishes nothing.');
    }

    public function test_publishes_nothing_when_nothing_is_stored(): void
    {
        $this->send(self::event('not mine', container: 'shop-db'));

        self::assertSame([], $this->publishedUpdates());
    }

    public function test_the_update_survives_the_queue(): void
    {
        $this->send(self::event('hello'));
        $update = $this->publishedUpdates()[0];

        /** @var SerializerInterface $serializer */
        $serializer = self::getContainer()->get('messenger.transport.symfony_serializer');
        $decoded = $serializer->decode($serializer->encode(new Envelope($update)))->getMessage();

        self::assertInstanceOf(Update::class, $decoded);
        self::assertSame($update->getTopics(), $decoded->getTopics());
        self::assertSame($update->getData(), $decoded->getData());
        self::assertTrue($decoded->isPrivate());
    }

    public function test_announces_the_stored_lines_to_the_alert_rules(): void
    {
        $this->send(self::event('one'), self::event('two', timestamp: '2026-11-26T10:00:01Z'));

        $events = $this->ingestedEvents();
        self::assertCount(1, $events);
        self::assertTrue($this->source->getId()->equals($events[0]->logSourceId));
        self::assertTrue($this->source->getService()->getId()->equals($events[0]->serviceId));
        $lineIds = array_map(static fn (LogLine $line): ?int => $line->getId(), $this->lines());
        self::assertEqualsCanonicalizing($lineIds, $events[0]->lineIds);
    }

    public function test_announces_only_the_lines_not_stored_before(): void
    {
        // The in-memory transport is reset with the services on every request, so each batch is checked on its own.
        $this->send(self::event('one'));
        $this->send(self::event('one'), self::event('two', timestamp: '2026-11-26T10:00:01Z'));
        $events = $this->ingestedEvents();
        self::assertCount(1, $events);
        self::assertCount(1, $events[0]->lineIds);

        $this->send(self::event('one'), self::event('two', timestamp: '2026-11-26T10:00:01Z'));
        self::assertSame([], $this->ingestedEvents(), 'A batch sent again in full announces nothing.');
    }

    private static function event(
        string $message,
        string $stream = 'stdout',
        string $timestamp = '2026-11-26T10:00:00.000000001Z',
        string $container = 'shop',
    ): string {
        return json_encode([
            'container_id' => self::DOCKER_ID,
            'container_name' => $container,
            'message' => $message,
            'stream' => $stream,
            'timestamp' => $timestamp,
        ], \JSON_THROW_ON_ERROR);
    }

    private function send(string ...$lines): void
    {
        $this->sendWith($this->token->value, ...$lines);
    }

    private function sendWith(string $token, string ...$lines): void
    {
        $this->client->request('POST', '/api/ingest/logs', server: [
            'CONTENT_TYPE' => 'application/x-ndjson',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ], content: implode("\n", $lines));
    }

    /** @return list<Update> */
    private function publishedUpdates(): array
    {
        /** @var InMemoryTransport $transport */
        $transport = self::getContainer()->get('messenger.transport.async');

        return array_values(array_filter(
            array_map(static fn (Envelope $e) => $e->getMessage(), $transport->getSent()),
            static fn (object $m) => $m instanceof Update,
        ));
    }

    /** @return list<LogLinesIngested> */
    private function ingestedEvents(): array
    {
        /** @var InMemoryTransport $transport */
        $transport = self::getContainer()->get('messenger.transport.async');

        return array_values(array_filter(
            array_map(static fn (Envelope $e) => $e->getMessage(), $transport->getSent()),
            static fn (object $m) => $m instanceof LogLinesIngested,
        ));
    }

    /** @return list<LogLine> */
    private function lines(): array
    {
        $this->entityManager->clear();

        return $this->entityManager->getRepository(LogLine::class)->findBy([], ['loggedAt' => 'ASC', 'id' => 'ASC']);
    }
}
