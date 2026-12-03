<?php

declare(strict_types=1);

namespace App\Alerting\Command;

use App\Alerting\Enum\TriggerType;
use App\Alerting\Validator\ValidAlertRule;
use App\Notification\Validator\ExistingNotificationChannel;
use App\Shared\Bus\Sync\Command;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/** The service stays: a rule is moved by creating it again. */
#[ValidAlertRule]
final readonly class UpdateAlertRule implements Command
{
    /**
     * @param array<string, mixed> $config     its fields depend on the trigger
     * @param list<Uuid>           $channelIds
     */
    public function __construct(
        public Uuid $id,
        /** The rule's own, for the validation of the check and log source. */
        public Uuid $serviceId,
        public TriggerType $trigger,
        public array $config,
        #[Assert\Count(min: 1, minMessage: 'Choose at least one channel.')]
        #[Assert\All([new ExistingNotificationChannel()])]
        public array $channelIds,
        public ?Uuid $checkId,
        /** On a log trigger, null watches every container of the service. */
        public ?Uuid $logSourceId,
        #[Assert\Range(min: 0, max: 604800)]
        public int $cooldownSeconds,
        /** A disabled rule is kept but sends nothing. */
        public bool $enabled,
    ) {}
}
