<?php

declare(strict_types=1);

namespace App\Notification\Validator;

use Symfony\Component\Validator\Constraint;

/** The value is the id of a notification channel that exists; null passes. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class ExistingNotificationChannel extends Constraint
{
    public string $message = 'Notification channel not found.';

    public function __construct(?string $message = null, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(groups: $groups, payload: $payload);

        $this->message = $message ?? $this->message;
    }
}
