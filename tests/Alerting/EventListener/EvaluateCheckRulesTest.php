<?php

declare(strict_types=1);

namespace App\Tests\Alerting\EventListener;

use App\Alerting\Entity\AlertRule;
use App\Alerting\Enum\RuleScope;
use App\Alerting\Enum\TriggerType;
use App\Monitoring\CheckExecutor;
use App\Monitoring\Entity\Check;
use App\Monitoring\Event\CheckExecuted;
use App\Notification\Command\SendToChannel;
use App\Notification\Entity\NotificationChannel;
use App\Tests\Alerting\AlertRuleFactory;
use App\Tests\Monitoring\DatabaseTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Uid\Uuid;

/**
 * CheckExecuted as the event worker on the "async" transport receives it.
 *
 * @internal
 *
 * @coversNothing
 */
final class EvaluateCheckRulesTest extends DatabaseTestCase
{
    use ClockSensitiveTrait;

    private MockClock $clock;
    private Check $check;
    private NotificationChannel $email;
    private NotificationChannel $discord;

    protected function setUp(): void
    {
        parent::setUp();
        $clock = self::mockTime('2026-12-03 12:00:00');
        \assert($clock instanceof MockClock);
        $this->clock = $clock;

        $this->check = $this->persistCheck(['url' => 'https://shop.com/health'], name: 'Homepage');
        $this->email = AlertRuleFactory::channel('email');
        $this->discord = AlertRuleFactory::channel('discord');
        $this->entityManager->persist($this->email);
        $this->entityManager->persist($this->discord);
        $this->entityManager->flush();
    }

    public function test_alert_goes_to_every_channel_once_the_failures_reach_the_threshold(): void
    {
        $this->mockHttp(new MockHttpClient(static fn () => new MockResponse('', ['http_code' => 503])));
        $rule = $this->persistRule(TriggerType::CHECK_FAILED, ['failures' => 3], [$this->email, $this->discord]);
        $executor = self::getContainer()->get(CheckExecutor::class);

        $executor->execute($this->check);
        $executor->execute($this->check);
        $this->handleEvents();
        self::assertSame([], $this->alerts());

        $executor->execute($this->check);
        $this->handleEvents();

        $alerts = $this->alerts();
        self::assertEqualsCanonicalizing(
            [$this->email->getId()->toRfc4122(), $this->discord->getId()->toRfc4122()],
            array_map(static fn (SendToChannel $alert): string => $alert->channelId->toRfc4122(), $alerts),
        );
        self::assertSame('shop / Homepage nie działa', $alerts[0]->message->subject);
        self::assertStringContainsString('Porażek z rzędu: 3.', $alerts[0]->message->content);
        self::assertStringContainsString('Expected HTTP 200, got 503', $alerts[0]->message->content);
        self::assertEquals(new \DateTimeImmutable('2026-12-03 12:00:00'), $this->reload($rule)->getLastFiredAt());
    }

    public function test_failures_past_the_threshold_send_nothing_more(): void
    {
        $this->persistRule(TriggerType::CHECK_FAILED, ['failures' => 3]);

        $this->receive($this->failure(3));
        $this->receive($this->failure(4));
        $this->receive($this->failure(5));

        self::assertCount(1, $this->alerts());
    }

    public function test_a_new_run_of_failures_alerts_again(): void
    {
        $this->persistRule(TriggerType::CHECK_FAILED, ['failures' => 2]);

        $this->receive($this->failure(2));
        $this->receive($this->success(previousFailures: 2));
        $this->receive($this->failure(1));
        $this->receive($this->failure(2));

        self::assertCount(2, $this->alerts());
    }

    public function test_recovery_alert_after_enough_failures(): void
    {
        $this->persistRule(TriggerType::CHECK_RECOVERED, ['afterFailures' => 3]);

        $this->receive($this->success(previousFailures: 2));
        self::assertSame([], $this->alerts());

        $this->receive($this->success(previousFailures: 3));

        $alerts = $this->alerts();
        self::assertCount(1, $alerts);
        self::assertSame('shop / Homepage znów działa', $alerts[0]->message->subject);
        self::assertStringContainsString('Porażek z rzędu przed nim: 3.', $alerts[0]->message->content);
    }

    public function test_success_after_success_is_no_recovery(): void
    {
        $this->persistRule(TriggerType::CHECK_RECOVERED, ['afterFailures' => 1]);

        $this->receive($this->success(previousFailures: 0));

        self::assertSame([], $this->alerts());
    }

    public function test_disabled_rule_sends_nothing(): void
    {
        $rule = $this->persistRule(TriggerType::CHECK_FAILED, ['failures' => 1]);
        $rule->update($rule->getTrigger(), $rule->getConfig(), $rule->getChannels(), $this->check, null, 0, false);
        $this->entityManager->flush();

        $this->receive($this->failure(1));

        self::assertSame([], $this->alerts());
    }

    public function test_rule_of_another_check_is_not_evaluated(): void
    {
        $this->persistRule(TriggerType::CHECK_FAILED, ['failures' => 1]);
        $other = $this->persistCheck(['url' => 'https://shop.com/cart'], name: 'Cart');

        $this->receive($this->failure(1, $other));

        self::assertSame([], $this->alerts());
    }

    public function test_cooldown_holds_back_the_next_alert(): void
    {
        $this->persistRule(TriggerType::CHECK_FAILED, ['failures' => 1], cooldownSeconds: 600);

        $this->receive($this->failure(1));
        $this->receive($this->success(previousFailures: 1));
        $this->clock->sleep(300);
        $this->receive($this->failure(1));
        self::assertCount(1, $this->alerts());

        $this->receive($this->success(previousFailures: 1));
        $this->clock->sleep(300);
        $this->receive($this->failure(1));
        self::assertCount(2, $this->alerts());
    }

    public function test_rule_with_an_invalid_stored_config_is_skipped_and_the_others_still_fire(): void
    {
        $broken = $this->persistRule(TriggerType::CHECK_FAILED, ['failures' => 1]);
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE alert_rules SET config = ? WHERE id = ?',
            ['{"failures": "many"}', $broken->getId()->toRfc4122()],
        );
        $this->entityManager->clear();
        $this->persistRule(TriggerType::CHECK_FAILED, ['failures' => 1], [$this->entityManager->find(NotificationChannel::class, $this->discord->getId())]);

        $this->receive($this->failure(1));

        $alerts = $this->alerts();
        self::assertCount(1, $alerts);
        self::assertTrue($this->discord->getId()->equals($alerts[0]->channelId));
    }

    /** A trigger without one would make the handler throw on every run of the check. */
    public function test_every_check_trigger_has_an_evaluator(): void
    {
        $triggers = array_filter(TriggerType::cases(), static fn (TriggerType $trigger): bool => $trigger->scope() === RuleScope::CHECK);
        foreach ($triggers as $trigger) {
            $this->persistRule($trigger, []);
        }

        // Past the defaults of both: 3 failures, then a success after at least 1.
        $this->receive($this->failure(3));
        $this->receive($this->success(previousFailures: 3));

        self::assertCount(\count($triggers), $this->alerts());
    }

    /**
     * @param array<string, mixed>           $config
     * @param null|list<NotificationChannel> $channels
     */
    private function persistRule(TriggerType $trigger, array $config, ?array $channels = null, int $cooldownSeconds = 0): AlertRule
    {
        $check = $this->entityManager->find(Check::class, $this->check->getId());
        \assert($check !== null);

        $rule = new AlertRule(
            Uuid::v7(),
            $check->getService(),
            $trigger,
            $config,
            $channels ?? [$this->entityManager->find(NotificationChannel::class, $this->email->getId())],
            check: $check,
            cooldownSeconds: $cooldownSeconds,
        );
        $this->entityManager->persist($rule);
        $this->entityManager->flush();

        return $rule;
    }

    private function failure(int $consecutiveFailures, ?Check $check = null): CheckExecuted
    {
        return $this->executed(false, $consecutiveFailures, max(0, $consecutiveFailures - 1), $check);
    }

    private function success(int $previousFailures): CheckExecuted
    {
        return $this->executed(true, 0, $previousFailures);
    }

    private function executed(bool $success, int $failures, int $previousFailures, ?Check $check = null): CheckExecuted
    {
        $check ??= $this->check;

        return new CheckExecuted(
            $check->getId(),
            $check->getService()->getId(),
            $success,
            120,
            new \DateTimeImmutable('2026-12-03 12:00:00'),
            $failures,
            $previousFailures,
            $success ? null : 'Expected HTTP 200, got 503',
        );
    }

    private function receive(CheckExecuted $event): void
    {
        $bus = self::getContainer()->get('event.bus');
        \assert($bus instanceof MessageBusInterface);

        $bus->dispatch(new Envelope($event, [new ReceivedStamp('async')]));
    }

    /** Handles the events the executor queued; the alerts stay on the transport. */
    private function handleEvents(): void
    {
        $transport = $this->transport('async');

        // get() hands out one message unless asked for more.
        foreach ($transport->get(\PHP_INT_MAX) as $envelope) {
            $message = $envelope->getMessage();

            if ($message instanceof CheckExecuted) {
                $this->receive($message);
            }

            if (!$message instanceof SendToChannel) {
                $transport->ack($envelope);
            }
        }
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
