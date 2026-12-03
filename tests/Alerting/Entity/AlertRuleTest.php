<?php

declare(strict_types=1);

namespace App\Tests\Alerting\Entity;

use App\Alerting\Entity\AlertRule;
use App\Alerting\Enum\RuleScope;
use App\Alerting\Enum\TriggerType;
use App\Tests\Alerting\AlertRuleFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * @internal
 *
 * @coversNothing
 */
final class AlertRuleTest extends TestCase
{
    public function test_scope_follows_from_the_trigger(): void
    {
        self::assertSame(RuleScope::CHECK, AlertRuleFactory::checkFailed()->getScope());
        self::assertSame(RuleScope::CONTAINER, AlertRuleFactory::logContains()->getScope());
    }

    public function test_container_rule_without_a_log_source_watches_the_whole_service(): void
    {
        $rule = AlertRuleFactory::logContains();

        self::assertNull($rule->getLogSource());
        self::assertNull($rule->getCheck());
    }

    public function test_check_rule_needs_a_check(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AlertRule(Uuid::v7(), AlertRuleFactory::service(), TriggerType::CHECK_FAILED, ['failures' => 3], []);
    }

    public function test_check_rule_takes_no_log_source(): void
    {
        $service = AlertRuleFactory::service();

        $this->expectException(\InvalidArgumentException::class);

        new AlertRule(
            Uuid::v7(),
            $service,
            TriggerType::CHECK_FAILED,
            ['failures' => 3],
            [],
            check: AlertRuleFactory::check($service),
            logSource: AlertRuleFactory::logSource($service),
        );
    }

    public function test_container_rule_takes_no_check(): void
    {
        $service = AlertRuleFactory::service();

        $this->expectException(\InvalidArgumentException::class);

        new AlertRule(Uuid::v7(), $service, TriggerType::LOG_CONTAINS, ['text' => 'ERROR'], [], check: AlertRuleFactory::check($service));
    }

    public function test_check_of_another_service_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AlertRule(
            Uuid::v7(),
            AlertRuleFactory::service('shop'),
            TriggerType::CHECK_FAILED,
            ['failures' => 3],
            [],
            check: AlertRuleFactory::check(AlertRuleFactory::service('blog')),
        );
    }

    public function test_log_source_of_another_service_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        AlertRuleFactory::logContains(
            service: AlertRuleFactory::service('shop'),
            logSource: AlertRuleFactory::logSource(AlertRuleFactory::service('blog')),
        );
    }

    public function test_a_channel_given_twice_is_kept_once(): void
    {
        $channel = AlertRuleFactory::channel();

        $rule = AlertRuleFactory::checkFailed(channels: [$channel, $channel]);

        self::assertSame([$channel], $rule->getChannels());
    }

    public function test_one_occurrence_is_enough_by_default(): void
    {
        $rule = AlertRuleFactory::logContains();

        self::assertTrue($rule->hit(new \DateTimeImmutable('2026-12-03 12:00:00'), 1, null));
    }

    public function test_occurrences_within_the_window_add_up(): void
    {
        $rule = AlertRuleFactory::logContains();

        self::assertFalse($rule->hit(new \DateTimeImmutable('2026-12-03 12:00:00'), 3, 60));
        self::assertFalse($rule->hit(new \DateTimeImmutable('2026-12-03 12:00:30'), 3, 60));
        self::assertTrue($rule->hit(new \DateTimeImmutable('2026-12-03 12:01:00'), 3, 60));
    }

    public function test_occurrence_past_the_window_starts_a_new_one(): void
    {
        $rule = AlertRuleFactory::logContains();
        $rule->hit(new \DateTimeImmutable('2026-12-03 12:00:00'), 3, 60);
        $rule->hit(new \DateTimeImmutable('2026-12-03 12:00:30'), 3, 60);

        self::assertFalse($rule->hit(new \DateTimeImmutable('2026-12-03 12:01:01'), 3, 60));

        self::assertEquals(new \DateTimeImmutable('2026-12-03 12:01:01'), $rule->getWindowStartedAt());
        self::assertSame(1, $rule->getWindowHits());
    }

    public function test_new_rule_is_not_cooling_down(): void
    {
        $rule = AlertRuleFactory::logContains(cooldownSeconds: 300);

        self::assertFalse($rule->isCoolingDown(new \DateTimeImmutable()));
    }

    public function test_fired_rule_cools_down_for_its_cooldown(): void
    {
        $rule = AlertRuleFactory::logContains(cooldownSeconds: 300);

        $rule->fired(new \DateTimeImmutable('2026-12-03 12:00:00'));

        self::assertTrue($rule->isCoolingDown(new \DateTimeImmutable('2026-12-03 12:04:59')));
        self::assertFalse($rule->isCoolingDown(new \DateTimeImmutable('2026-12-03 12:05:00')));
    }

    public function test_rule_without_a_cooldown_never_cools_down(): void
    {
        $rule = AlertRuleFactory::logContains();

        $rule->fired(new \DateTimeImmutable('2026-12-03 12:00:00'));

        self::assertFalse($rule->isCoolingDown(new \DateTimeImmutable('2026-12-03 12:00:00')));
    }

    public function test_firing_counts_occurrences_from_zero_again(): void
    {
        $rule = AlertRuleFactory::logContains();
        $rule->hit(new \DateTimeImmutable('2026-12-03 12:00:00'), 3, 60);
        $rule->hit(new \DateTimeImmutable('2026-12-03 12:00:10'), 3, 60);

        $rule->fired(new \DateTimeImmutable('2026-12-03 12:00:10'));

        self::assertNull($rule->getWindowStartedAt());
        self::assertSame(0, $rule->getWindowHits());
        self::assertFalse($rule->hit(new \DateTimeImmutable('2026-12-03 12:00:20'), 3, 60));
    }

    public function test_new_config_starts_the_counting_and_the_cooldown_over(): void
    {
        $rule = AlertRuleFactory::logContains(cooldownSeconds: 300);
        $rule->fired(new \DateTimeImmutable('2026-12-03 12:00:00'));
        $rule->hit(new \DateTimeImmutable('2026-12-03 12:00:10'), 3, 60);

        $rule->update(TriggerType::LOG_CONTAINS, ['text' => 'FATAL'], $rule->getChannels(), null, null, 300, true);

        self::assertNull($rule->getLastFiredAt());
        self::assertNull($rule->getWindowStartedAt());
        self::assertSame(0, $rule->getWindowHits());
    }

    public function test_new_subject_starts_the_counting_over(): void
    {
        $rule = AlertRuleFactory::logContains();
        $rule->hit(new \DateTimeImmutable('2026-12-03 12:00:00'), 3, 60);

        $rule->update(
            TriggerType::LOG_CONTAINS,
            ['text' => 'ERROR'],
            $rule->getChannels(),
            null,
            AlertRuleFactory::logSource($rule->getService()),
            0,
            true,
        );

        self::assertSame(0, $rule->getWindowHits());
    }

    public function test_new_channels_and_cooldown_keep_the_state(): void
    {
        $rule = AlertRuleFactory::logContains(config: ['occurrences' => 3, 'windowSeconds' => 60, 'text' => 'ERROR']);
        $rule->fired(new \DateTimeImmutable('2026-12-03 12:00:00'));
        $rule->hit(new \DateTimeImmutable('2026-12-03 12:00:10'), 3, 60);
        $discord = AlertRuleFactory::channel('discord');

        // Same config in another key order.
        $rule->update(TriggerType::LOG_CONTAINS, ['text' => 'ERROR', 'windowSeconds' => 60, 'occurrences' => 3], [$discord], null, null, 600, false);

        self::assertSame([$discord], $rule->getChannels());
        self::assertSame(600, $rule->getCooldownSeconds());
        self::assertFalse($rule->isEnabled());
        self::assertEquals(new \DateTimeImmutable('2026-12-03 12:00:00'), $rule->getLastFiredAt());
        self::assertSame(1, $rule->getWindowHits());
    }

    public function test_update_checks_the_subject_too(): void
    {
        $rule = AlertRuleFactory::checkFailed();

        $this->expectException(\InvalidArgumentException::class);

        $rule->update(TriggerType::LOG_CONTAINS, ['text' => 'ERROR'], [], $rule->getCheck(), null, 0, true);
    }
}
