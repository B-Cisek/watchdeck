<?php

declare(strict_types=1);

namespace App\Alerting\Controller\Response;

use App\Alerting\Entity\AlertRule;
use App\Alerting\Enum\RuleScope;
use App\Alerting\Enum\TriggerType;
use App\Notification\Entity\NotificationChannel;
use Symfony\Component\Uid\Uuid;

final readonly class AlertRuleResponse
{
    /**
     * @param array<string, mixed> $config
     * @param list<Uuid>           $channelIds
     */
    public function __construct(
        public Uuid $id,
        public Uuid $serviceId,
        public RuleScope $scope,
        public TriggerType $trigger,
        public array $config,
        public ?Uuid $checkId,
        /** Null on a container rule: every container of the service. */
        public ?Uuid $logSourceId,
        public array $channelIds,
        public int $cooldownSeconds,
        public bool $enabled,
        public ?\DateTimeImmutable $lastFiredAt,
    ) {}

    public static function fromEntity(AlertRule $rule): self
    {
        return new self(
            $rule->getId(),
            $rule->getService()->getId(),
            $rule->getScope(),
            $rule->getTrigger(),
            $rule->getConfig(),
            $rule->getCheck()?->getId(),
            $rule->getLogSource()?->getId(),
            array_map(static fn (NotificationChannel $channel): Uuid => $channel->getId(), $rule->getChannels()),
            $rule->getCooldownSeconds(),
            $rule->isEnabled(),
            $rule->getLastFiredAt(),
        );
    }
}
