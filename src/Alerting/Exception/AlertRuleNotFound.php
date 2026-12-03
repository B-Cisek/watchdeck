<?php

declare(strict_types=1);

namespace App\Alerting\Exception;

use App\Shared\Exception\NotFoundException;
use Symfony\Component\Uid\Uuid;

final class AlertRuleNotFound extends NotFoundException
{
    public function __construct(
        public readonly Uuid $ruleId,
    ) {
        parent::__construct('Alert rule not found.');
    }
}
