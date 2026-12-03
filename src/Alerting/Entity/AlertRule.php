<?php

declare(strict_types=1);

namespace App\Alerting\Entity;

use App\Alerting\Enum\RuleScope;
use App\Alerting\Enum\TriggerType;
use App\Alerting\Repository\AlertRuleRepository;
use App\Catalog\Entity\Service;
use App\Logs\Entity\LogSource;
use App\Monitoring\Entity\Check;
use App\Notification\Entity\NotificationChannel;
use App\Shared\Doctrine\TimestampTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * When to notify, and on which channels. Watches one check, one container, or every container of
 * its service (a container rule without a log source).
 */
#[ORM\Entity(repositoryClass: AlertRuleRepository::class)]
#[ORM\Table(name: '`alert_rules`')]
class AlertRule
{
    use TimestampTrait;

    /** @var Collection<int, NotificationChannel> */
    #[ORM\ManyToMany(targetEntity: NotificationChannel::class)]
    #[ORM\JoinTable(name: '`alert_rule_channels`')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Collection $channels;

    /** For the cooldown. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastFiredAt = null;

    /** When the first occurrence still counted was logged; null when none is counted. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $windowStartedAt = null;

    #[ORM\Column]
    private int $windowHits = 0;

    /**
     * @param array<string, mixed>          $config   its fields depend on the trigger
     * @param iterable<NotificationChannel> $channels
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: UuidType::NAME, unique: true)]
        private readonly Uuid $id,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private readonly Service $service,
        #[ORM\Column(length: 30, enumType: TriggerType::class)]
        private TriggerType $trigger,
        #[ORM\Column(type: Types::JSONB)]
        private array $config,
        iterable $channels,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
        private ?Check $check = null,
        /** A container rule without one watches every container of the service. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
        private ?LogSource $logSource = null,
        /** After an alert, no other one is sent for this long. */
        #[ORM\Column]
        private int $cooldownSeconds = 0,
        #[ORM\Column]
        private bool $enabled = true,
    ) {
        $this->assertSubject($trigger, $check, $logSource);

        $this->channels = new ArrayCollection();
        $this->replaceChannels($channels);
        $this->createdAt = new \DateTimeImmutable();
    }

    /**
     * Another trigger, config or subject starts the counting and the cooldown over:
     * they were about something else.
     *
     * @param array<string, mixed>          $config
     * @param iterable<NotificationChannel> $channels
     */
    public function update(
        TriggerType $trigger,
        array $config,
        iterable $channels,
        ?Check $check,
        ?LogSource $logSource,
        int $cooldownSeconds,
        bool $enabled,
    ): void {
        $this->assertSubject($trigger, $check, $logSource);

        // Loose comparison: jsonb does not keep the key order.
        $changed = $trigger !== $this->trigger
            || $config != $this->config
            || $check !== $this->check
            || $logSource !== $this->logSource;

        $this->trigger = $trigger;
        $this->config = $config;
        $this->check = $check;
        $this->logSource = $logSource;
        $this->cooldownSeconds = $cooldownSeconds;
        $this->enabled = $enabled;
        $this->replaceChannels($channels);

        if ($changed) {
            $this->lastFiredAt = null;
            $this->resetWindow();
        }
    }

    /**
     * Counts one occurrence logged at $at. The window starts at the first occurrence counted;
     * one past it starts a new window.
     *
     * @return bool whether $occurrences are reached within the window
     */
    public function hit(\DateTimeImmutable $at, int $occurrences, ?int $windowSeconds): bool
    {
        $windowEnded = $this->windowStartedAt !== null
            && $windowSeconds !== null
            && $at > $this->windowStartedAt->modify(\sprintf('+%d seconds', $windowSeconds));

        if ($this->windowStartedAt === null || $windowEnded) {
            $this->windowStartedAt = $at;
            $this->windowHits = 0;
        }

        return ++$this->windowHits >= $occurrences;
    }

    public function isCoolingDown(\DateTimeImmutable $now): bool
    {
        return $this->lastFiredAt !== null
            && $now < $this->lastFiredAt->modify(\sprintf('+%d seconds', $this->cooldownSeconds));
    }

    /** An alert was sent: the cooldown starts and the occurrences are counted from zero again. */
    public function fired(\DateTimeImmutable $at): void
    {
        $this->lastFiredAt = $at;
        $this->resetWindow();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getService(): Service
    {
        return $this->service;
    }

    public function getScope(): RuleScope
    {
        return $this->trigger->scope();
    }

    public function getTrigger(): TriggerType
    {
        return $this->trigger;
    }

    /** @return array<string, mixed> */
    public function getConfig(): array
    {
        return $this->config;
    }

    /** @return list<NotificationChannel> */
    public function getChannels(): array
    {
        return array_values($this->channels->toArray());
    }

    public function getCheck(): ?Check
    {
        return $this->check;
    }

    public function getLogSource(): ?LogSource
    {
        return $this->logSource;
    }

    public function getCooldownSeconds(): int
    {
        return $this->cooldownSeconds;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getLastFiredAt(): ?\DateTimeImmutable
    {
        return $this->lastFiredAt;
    }

    public function getWindowStartedAt(): ?\DateTimeImmutable
    {
        return $this->windowStartedAt;
    }

    public function getWindowHits(): int
    {
        return $this->windowHits;
    }

    /** The request is validated before; this only keeps a bug from storing a rule that can never fire. */
    private function assertSubject(TriggerType $trigger, ?Check $check, ?LogSource $logSource): void
    {
        $valid = match ($trigger->scope()) {
            RuleScope::CHECK => $check !== null && $logSource === null
                && $check->getService()->getId()->equals($this->service->getId()),
            RuleScope::CONTAINER => $check === null
                && ($logSource === null || $logSource->getService()->getId()->equals($this->service->getId())),
        };

        if (!$valid) {
            throw new \InvalidArgumentException(\sprintf('The subject does not fit a %s rule of service %s.', $trigger->value, $this->service->getId()));
        }
    }

    /** @param iterable<NotificationChannel> $channels */
    private function replaceChannels(iterable $channels): void
    {
        $this->channels->clear();

        foreach ($channels as $channel) {
            if (!$this->channels->contains($channel)) {
                $this->channels->add($channel);
            }
        }
    }

    private function resetWindow(): void
    {
        $this->windowStartedAt = null;
        $this->windowHits = 0;
    }
}
