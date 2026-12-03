<?php

declare(strict_types=1);

namespace App\Tests\Alerting\EventListener;

use App\Alerting\Entity\AlertRule;
use App\Alerting\Enum\RuleScope;
use App\Alerting\Enum\TriggerType;
use App\Catalog\Entity\Service;
use App\Logs\Entity\LogLine;
use App\Logs\Entity\LogSource;
use App\Logs\Enum\LogStream;
use App\Logs\Event\LogLinesIngested;
use App\Notification\Command\SendToChannel;
use App\Notification\Entity\NotificationChannel;
use App\Tests\Alerting\AlertRuleFactory;
use App\Tests\Monitoring\DatabaseTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Uid\Uuid;

/**
 * LogLinesIngested as the event worker on the "async" transport receives it.
 *
 * @internal
 *
 * @coversNothing
 */
final class EvaluateLogRulesTest extends DatabaseTestCase
{
    use ClockSensitiveTrait;

    private MockClock $clock;
    private Service $service;
    private LogSource $app;
    private LogSource $db;
    private NotificationChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();
        $clock = self::mockTime('2026-12-03 12:30:00');
        \assert($clock instanceof MockClock);
        $this->clock = $clock;

        $this->service = AlertRuleFactory::service('shop');
        $this->app = AlertRuleFactory::logSource($this->service, 'shop-app');
        $this->db = AlertRuleFactory::logSource($this->service, 'shop-db');
        $this->channel = AlertRuleFactory::channel();
        $this->persist($this->service, $this->app, $this->db, $this->channel);
    }

    public function test_line_containing_the_text_sends_an_alert(): void
    {
        $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'ERROR'], $this->app);

        $this->ingest($this->app, ['12:00:00' => 'GET / 200', '12:00:01' => 'php.error: Undefined index']);

        $alerts = $this->alerts();
        self::assertCount(1, $alerts);
        self::assertTrue($this->channel->getId()->equals($alerts[0]->channelId));
        self::assertSame('shop / shop-app: log zawiera „ERROR”', $alerts[0]->message->subject);
        self::assertSame("Linia z 2026-12-03 12:00:01:\nphp.error: Undefined index", $alerts[0]->message->content);
    }

    public function test_case_sensitive_text_skips_another_case(): void
    {
        $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'ERROR', 'caseSensitive' => true], $this->app);

        $this->ingest($this->app, ['12:00:00' => 'php.error: Undefined index']);

        self::assertSame([], $this->alerts());
    }

    public function test_line_matching_the_regex_sends_an_alert(): void
    {
        $this->persistRule(TriggerType::LOG_REGEX, ['pattern' => '/" 5\d\d \d+$/'], $this->app);

        $this->ingest($this->app, ['12:00:00' => '"GET / HTTP/1.1" 200 512', '12:00:01' => '"GET /cart HTTP/1.1" 502 0']);

        $alerts = $this->alerts();
        self::assertCount(1, $alerts);
        self::assertSame('shop / shop-app: log pasuje do /" 5\d\d \d+$/', $alerts[0]->message->subject);
    }

    public function test_a_burst_of_matching_lines_is_one_alert(): void
    {
        $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'ERROR'], $this->app);

        $this->ingest($this->app, ['12:00:00' => 'ERROR a', '12:00:01' => 'ERROR b', '12:00:02' => 'ERROR c']);

        self::assertCount(1, $this->alerts());
    }

    public function test_occurrences_within_the_window_add_up_across_batches(): void
    {
        $rule = $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'timeout', 'occurrences' => 3, 'windowSeconds' => 600], $this->app);

        $this->ingest($this->app, ['12:00:00' => 'db timeout', '12:04:00' => 'db timeout']);
        self::assertSame([], $this->alerts());

        $this->ingest($this->app, ['12:09:00' => 'redis timeout']);

        $alerts = $this->alerts();
        self::assertCount(1, $alerts);
        self::assertSame(
            "Wystąpień: 3 w oknie 10 min (od 2026-12-03 12:00:00).\nOstatnia linia z 2026-12-03 12:09:00:\nredis timeout",
            $alerts[0]->message->content,
        );
        self::assertSame(0, $this->reload($rule)->getWindowHits(), 'The alert starts the count over.');
    }

    public function test_occurrences_past_the_window_do_not_add_up(): void
    {
        $rule = $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'timeout', 'occurrences' => 3, 'windowSeconds' => 600], $this->app);

        $this->ingest($this->app, ['12:00:00' => 'db timeout', '12:04:00' => 'db timeout']);
        $this->ingest($this->app, ['12:11:00' => 'db timeout']);

        self::assertSame([], $this->alerts());
        self::assertSame(1, $this->reload($rule)->getWindowHits());
    }

    public function test_cooldown_holds_back_alerts_and_counts_nothing(): void
    {
        $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'ERROR'], $this->app, cooldownSeconds: 600);

        $this->ingest($this->app, ['12:00:00' => 'ERROR a']);
        $this->clock->sleep(300);
        $this->ingest($this->app, ['12:05:00' => 'ERROR b']);
        self::assertCount(1, $this->alerts());

        $this->clock->sleep(300);
        $this->ingest($this->app, ['12:10:00' => 'ERROR c']);
        self::assertCount(2, $this->alerts());
    }

    public function test_service_rule_watches_every_container_of_the_service(): void
    {
        $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'FATAL'], null);

        $this->ingest($this->db, ['12:00:00' => 'FATAL: the database system is shutting down']);

        $alerts = $this->alerts();
        self::assertCount(1, $alerts);
        self::assertSame('shop / shop-db: log zawiera „FATAL”', $alerts[0]->message->subject);
    }

    public function test_rule_of_another_container_is_not_evaluated(): void
    {
        $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'ERROR'], $this->app);

        $this->ingest($this->db, ['12:00:00' => 'ERROR in db']);

        self::assertSame([], $this->alerts());
    }

    public function test_rule_of_another_service_is_not_evaluated(): void
    {
        $blog = AlertRuleFactory::service('blog');
        $this->persist($blog);
        $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'ERROR'], null, service: $blog);

        $this->ingest($this->app, ['12:00:00' => 'ERROR']);

        self::assertSame([], $this->alerts());
    }

    public function test_disabled_rule_sends_nothing(): void
    {
        $rule = $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'ERROR'], $this->app);
        $rule->update($rule->getTrigger(), $rule->getConfig(), $rule->getChannels(), null, $this->app, 0, false);
        $this->entityManager->flush();

        $this->ingest($this->app, ['12:00:00' => 'ERROR']);

        self::assertSame([], $this->alerts());
    }

    public function test_only_the_lines_of_the_batch_are_counted(): void
    {
        $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'ERROR', 'occurrences' => 2, 'windowSeconds' => 600], $this->app);
        $this->persistLines($this->app, ['11:59:00' => 'ERROR stored before the rule saw it']);

        $this->ingest($this->app, ['12:00:00' => 'ERROR']);

        self::assertSame([], $this->alerts());
    }

    public function test_long_line_is_cut_in_the_alert(): void
    {
        $this->persistRule(TriggerType::LOG_CONTAINS, ['text' => 'ERROR'], $this->app);

        $this->ingest($this->app, ['12:00:00' => 'ERROR '.str_repeat('x', 1000)]);

        $content = $this->alerts()[0]->message->content;
        self::assertStringEndsWith('…', $content);
        self::assertLessThan(600, mb_strlen($content));
    }

    public function test_regex_failing_on_a_line_counts_as_no_match(): void
    {
        // Matches through "|b" once "(a+)+$" gives up, which takes 2^15 steps on this line.
        $this->persistRule(TriggerType::LOG_REGEX, ['pattern' => '/(a+)+$|b/'], $this->app);
        $line = str_repeat('a', 15).'b';
        $backtrackLimit = (string) \ini_get('pcre.backtrack_limit');
        $jit = (string) \ini_get('pcre.jit');
        // Without the JIT the backtracking limit applies, and this one is too low for the line.
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '100');

        try {
            $this->ingest($this->app, ['12:00:00' => $line]);
        } finally {
            ini_set('pcre.backtrack_limit', $backtrackLimit);
            ini_set('pcre.jit', $jit);
        }
        self::assertSame([], $this->alerts());

        $this->ingest($this->app, ['12:00:01' => $line]);
        self::assertCount(1, $this->alerts(), 'With the default limits the same line matches.');
    }

    public function test_every_log_trigger_has_an_evaluator(): void
    {
        $configs = [
            TriggerType::LOG_CONTAINS->value => ['text' => 'x'],
            TriggerType::LOG_REGEX->value => ['pattern' => '/x/'],
        ];
        $triggers = array_filter(TriggerType::cases(), static fn (TriggerType $trigger): bool => $trigger->scope() === RuleScope::CONTAINER);
        foreach ($triggers as $trigger) {
            self::assertArrayHasKey($trigger->value, $configs, 'Add a sample config for the new log trigger.');
            $this->persistRule($trigger, $configs[$trigger->value], $this->app);
        }

        $this->ingest($this->app, ['12:00:00' => 'x']);

        self::assertCount(\count($triggers), $this->alerts());
    }

    /** @param array<string, mixed> $config */
    private function persistRule(TriggerType $trigger, array $config, ?LogSource $logSource, int $cooldownSeconds = 0, ?Service $service = null): AlertRule
    {
        $rule = new AlertRule(
            Uuid::v7(),
            $service ?? $this->service,
            $trigger,
            $config,
            [$this->channel],
            logSource: $logSource,
            cooldownSeconds: $cooldownSeconds,
        );
        $this->persist($rule);

        return $rule;
    }

    /**
     * Stores the lines, then hands their batch to the worker.
     *
     * @param array<string, string> $lines messages by the time they were logged on 2026-12-03
     */
    private function ingest(LogSource $source, array $lines): void
    {
        $ids = array_map(static fn (LogLine $line): int => (int) $line->getId(), $this->persistLines($source, $lines));

        $bus = self::getContainer()->get('event.bus');
        \assert($bus instanceof MessageBusInterface);
        $bus->dispatch(new Envelope(
            new LogLinesIngested($source->getId(), $source->getService()->getId(), $ids),
            [new ReceivedStamp('async')],
        ));
    }

    /**
     * @param array<string, string> $lines
     *
     * @return list<LogLine>
     */
    private function persistLines(LogSource $source, array $lines): array
    {
        $entities = [];
        foreach ($lines as $time => $message) {
            $entities[] = new LogLine(
                $source,
                'a1b2c3',
                new \DateTimeImmutable('2026-12-03 '.$time),
                LogStream::STDOUT,
                $message,
                hash('sha256', Uuid::v7()->toRfc4122()),
            );
        }
        $this->persist(...$entities);

        return $entities;
    }

    private function persist(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }

        $this->entityManager->flush();
    }

    /** @return list<SendToChannel> */
    private function alerts(): array
    {
        return array_values(array_filter(
            array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), $this->transport('async')->getSent()),
            static fn (object $message): bool => $message instanceof SendToChannel,
        ));
    }

    private function reload(AlertRule $rule): AlertRule
    {
        $this->entityManager->clear();

        return $this->entityManager->find(AlertRule::class, $rule->getId()) ?? self::fail('Rule gone.');
    }
}
