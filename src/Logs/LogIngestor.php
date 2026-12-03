<?php

declare(strict_types=1);

namespace App\Logs;

use App\Logs\Controller\Response\LogLineResponse;
use App\Logs\Entity\LogSource;
use App\Logs\Enum\LogStream;
use App\Logs\Event\LogLinesIngested;
use App\Logs\Repository\LogLineRepository;
use App\Logs\Repository\LogSourceRepository;
use App\Logs\Vector\VectorLogEvent;
use App\Shared\Bus\Async\EventBus;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Serializer\SerializerInterface;

final readonly class LogIngestor
{
    public function __construct(
        private Connection $connection,
        private LogLineRepository $logLines,
        private LogSourceRepository $logSources,
        private LoggerInterface $logger,
        private MessageBusInterface $commandAsyncBus,
        private SerializerInterface $serializer,
        private EventBus $eventBus,
    ) {}

    /**
     * Stores the whole batch or nothing, so a retried batch is never half there.
     * Then publishes the lines stored, so a retried batch is not shown twice either.
     *
     * @param list<VectorLogEvent> $events
     *
     * @return int lines stored, duplicates excluded
     */
    public function ingest(LogSource $source, array $events): int
    {
        $rows = [];
        $loggedAts = [];
        $lastLogAt = null;

        foreach ($events as $event) {
            // Guards against a config edited by hand to send other containers to this source.
            if ($event->containerName !== $source->getContainerName()) {
                $this->logger->warning('Skipped log event of container {container} sent to log source {source}', [
                    'container' => $event->containerName,
                    'source' => $source->getId()->toRfc4122(),
                ]);

                continue;
            }

            $loggedAt = new \DateTimeImmutable($event->timestamp)->setTimezone(new \DateTimeZone(date_default_timezone_get()));
            if ($lastLogAt === null || $loggedAt > $lastLogAt) {
                $lastLogAt = $loggedAt;
            }

            $hash = $this->hash($source, $event);
            $loggedAts[$hash] = $loggedAt;
            $rows[] = [
                'log_source_id' => $source->getId()->toRfc4122(),
                'docker_id' => $event->containerId,
                'logged_at' => $loggedAt->format('Y-m-d H:i:s.u'),
                'stream' => $event->stream,
                // PostgreSQL rejects the NUL byte in text columns.
                'message' => str_replace("\0", '', $event->message),
                'event_hash' => $hash,
            ];
        }

        if ($lastLogAt === null) {
            return 0;
        }

        $inserted = $this->connection->transactional(function () use ($source, $rows, $lastLogAt): array {
            $inserted = $this->logLines->insertIgnoringDuplicates($rows);
            $this->logSources->touchLastLogAt($source, $lastLogAt);

            return $inserted;
        });

        // After the commit: a rolled back batch must not show up in the browser, nor reach the alert rules.
        $this->publish($source, $rows, $loggedAts, $inserted);
        $this->announce($source, $inserted);

        return \count($inserted);
    }

    /**
     * Through the queue, so a slow or stopped hub never fails the batch and makes Vector send it again.
     *
     * @param list<array{log_source_id: string, docker_id: string, logged_at: string, stream: string, message: string, event_hash: string}> $rows
     * @param array<string, \DateTimeImmutable>                                                                                             $loggedAts by event_hash
     * @param array<string, int>                                                                                                            $inserted  ids by event_hash
     */
    private function publish(LogSource $source, array $rows, array $loggedAts, array $inserted): void
    {
        $lines = [];
        foreach ($rows as $row) {
            $id = $inserted[$row['event_hash']] ?? null;
            if ($id === null) {
                continue;
            }

            $lines[] = new LogLineResponse(
                $id,
                $source->getId(),
                $source->getContainerName(),
                $loggedAts[$row['event_hash']],
                LogStream::from($row['stream']),
                $row['message'],
            );
        }

        if ($lines === []) {
            return;
        }

        try {
            $this->commandAsyncBus->dispatch(new Update(LogTopic::of($source), $this->serializer->serialize($lines, 'json'), private: true));
        } catch (MessengerException $e) {
            // The lines are stored; the browser gets them on its next fetch.
            $this->logger->error('Could not queue the live update of log source {source}', [
                'source' => $source->getId()->toRfc4122(),
                'exception' => $e,
            ]);
        }
    }

    /**
     * Only the lines stored now, so a batch Vector sends again is not counted twice by the alert rules.
     *
     * @param array<string, int> $inserted ids by event_hash
     */
    private function announce(LogSource $source, array $inserted): void
    {
        if ($inserted === []) {
            return;
        }

        try {
            $this->eventBus->dispatch(new LogLinesIngested($source->getId(), $source->getService()->getId(), array_values($inserted)));
        } catch (MessengerException $e) {
            // The lines are stored; only the alert rules miss this batch.
            $this->logger->error('Could not queue the lines of log source {source} for the alert rules', [
                'source' => $source->getId()->toRfc4122(),
                'exception' => $e,
            ]);
        }
    }

    /** From the raw timestamp: two lines in the same microsecond still differ in nanoseconds. */
    private function hash(LogSource $source, VectorLogEvent $event): string
    {
        return hash('sha256', implode("\0", [
            $source->getId()->toRfc4122(),
            $event->containerId,
            $event->timestamp,
            $event->stream,
            $event->message,
        ]));
    }
}
