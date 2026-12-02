<?php

declare(strict_types=1);

namespace App\Notification\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * On a notification channel command: its config fits its type. Violations are reported under
 * "config.<field>", as the fields depend on the type and no property constraint can know them.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class ValidChannelConfig extends Constraint
{
    public function __construct(?array $groups = null, mixed $payload = null)
    {
        parent::__construct(groups: $groups, payload: $payload);
    }

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
