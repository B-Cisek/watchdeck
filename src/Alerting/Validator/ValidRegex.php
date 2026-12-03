<?php

declare(strict_types=1);

namespace App\Alerting\Validator;

use Symfony\Component\Validator\Constraint;

/** The value is a PCRE pattern preg_match() accepts, delimiters included; null and "" pass. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class ValidRegex extends Constraint
{
    public string $message = 'This value is not a valid regular expression.';

    public function __construct(?string $message = null, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(groups: $groups, payload: $payload);

        $this->message = $message ?? $this->message;
    }
}
