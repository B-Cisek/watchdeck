<?php

declare(strict_types=1);

namespace App\Alerting\Controller\Request;

use App\Alerting\Enum\TriggerType;
use Symfony\Component\Uid\Uuid;

/** Validated on CreateAlertRule / UpdateAlertRule. */
final readonly class AlertRuleRequest
{
    /**
     * @param array<string, mixed> $config     its fields depend on the trigger; left out, the defaults
     * @param list<Uuid>           $channelIds
     */
    public function __construct(
        public TriggerType $trigger,
        public array $channelIds,
        public array $config = [],
        /** Required by a check trigger. */
        public ?Uuid $checkId = null,
        /** On a log trigger, left out to watch every container of the service. */
        public ?Uuid $logSourceId = null,
        /** After an alert, no other one is sent for this long. */
        public int $cooldownSeconds = 0,
        public bool $enabled = true,
    ) {}
}
