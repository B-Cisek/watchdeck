<?php

declare(strict_types=1);

namespace App\Alerting\Controller\Request;

use Symfony\Component\Uid\Uuid;

/** Both left out: every rule. */
final readonly class AlertRulesQuery
{
    public function __construct(
        /** Every rule of the service: of its checks and of its containers. */
        public ?Uuid $serviceId = null,
        public ?Uuid $checkId = null,
    ) {}
}
