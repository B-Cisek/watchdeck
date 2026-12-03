<?php

declare(strict_types=1);

namespace App\Alerting\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * On an alert rule command: its config fits its trigger (violations under "config.<field>"), and it
 * watches what its trigger needs, of its own service: a check for a check trigger; for a log
 * trigger a log source, or nothing for every container of the service.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class ValidAlertRule extends Constraint
{
    public string $required = 'This value should not be blank.';
    public string $notAllowed = 'This field is not allowed for this trigger.';
    public string $checkNotFound = 'Check not found.';
    public string $logSourceNotFound = 'Log source not found.';

    public function __construct(?array $groups = null, mixed $payload = null)
    {
        parent::__construct(groups: $groups, payload: $payload);
    }

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
