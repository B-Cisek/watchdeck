<?php

declare(strict_types=1);

namespace App\Tests\Alerting\Entity;

use App\Alerting\Entity\AlertRule;
use App\Alerting\Enum\TriggerType;
use App\Tests\Alerting\AlertRuleFactory;
use App\Tests\Monitoring\DatabaseTestCase;

/**
 * @internal
 *
 * @coversNothing
 */
final class AlertRulePersistenceTest extends DatabaseTestCase
{
    public function test_rule_is_stored_with_its_subject_channels_and_state(): void
    {
        $service = AlertRuleFactory::service();
        $logSource = AlertRuleFactory::logSource($service);
        $email = AlertRuleFactory::channel('email');
        $discord = AlertRuleFactory::channel('discord');
        $rule = AlertRuleFactory::logContains(logSource: $logSource, config: ['text' => 'ERROR', 'occurrences' => 3, 'windowSeconds' => 60]);
        $rule->update(TriggerType::LOG_CONTAINS, $rule->getConfig(), [$email, $discord], null, $logSource, 300, true);
        $rule->hit(new \DateTimeImmutable('2026-12-03 12:00:00'), 3, 60);
        $this->persist($service, $logSource, $email, $discord, $rule);

        $stored = $this->entityManager->find(AlertRule::class, $rule->getId());

        self::assertNotNull($stored);
        self::assertSame(TriggerType::LOG_CONTAINS, $stored->getTrigger());
        self::assertEquals(['text' => 'ERROR', 'occurrences' => 3, 'windowSeconds' => 60], $stored->getConfig());
        self::assertTrue($logSource->getId()->equals($stored->getLogSource()?->getId()));
        self::assertEqualsCanonicalizing(['email', 'discord'], array_map(static fn ($channel) => $channel->getName(), $stored->getChannels()));
        self::assertSame(300, $stored->getCooldownSeconds());
        self::assertEquals(new \DateTimeImmutable('2026-12-03 12:00:00'), $stored->getWindowStartedAt());
        self::assertSame(1, $stored->getWindowHits());
    }

    public function test_deleting_a_channel_takes_it_off_the_rule(): void
    {
        $email = AlertRuleFactory::channel('email');
        $discord = AlertRuleFactory::channel('discord');
        $check = AlertRuleFactory::check(AlertRuleFactory::service());
        $rule = AlertRuleFactory::checkFailed($check, [$email, $discord]);
        $this->persist($check->getService(), $check, $email, $discord, $rule);

        $this->entityManager->getConnection()->executeStatement('DELETE FROM notification_channels WHERE id = ?', [$email->getId()->toRfc4122()]);
        $this->entityManager->clear();

        $stored = $this->entityManager->find(AlertRule::class, $rule->getId());
        self::assertNotNull($stored);
        self::assertSame(['discord'], array_map(static fn ($channel) => $channel->getName(), $stored->getChannels()));
    }

    public function test_deleting_the_check_deletes_its_rules(): void
    {
        $check = AlertRuleFactory::check(AlertRuleFactory::service());
        $channel = AlertRuleFactory::channel();
        $rule = AlertRuleFactory::checkFailed($check, [$channel]);
        $this->persist($check->getService(), $check, $channel, $rule);

        $this->entityManager->getConnection()->executeStatement('DELETE FROM checks WHERE id = ?', [$check->getId()->toRfc4122()]);
        $this->entityManager->clear();

        self::assertNull($this->entityManager->find(AlertRule::class, $rule->getId()));
    }

    private function persist(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }

        $this->entityManager->flush();
        $this->entityManager->clear();
    }
}
