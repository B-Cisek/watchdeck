<?php

declare(strict_types=1);

namespace App\Catalog\Validator;

use Symfony\Component\Validator\Constraint;

/** The value is the id of a service group that exists; null passes. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class ExistingServiceGroup extends Constraint
{
    public string $message = 'Service group not found.';

    public function __construct(?string $message = null, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(groups: $groups, payload: $payload);

        $this->message = $message ?? $this->message;
    }
}
