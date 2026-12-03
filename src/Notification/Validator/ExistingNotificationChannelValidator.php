<?php

declare(strict_types=1);

namespace App\Notification\Validator;

use App\Notification\Repository\NotificationChannelRepository;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class ExistingNotificationChannelValidator extends ConstraintValidator
{
    public function __construct(private readonly NotificationChannelRepository $channels) {}

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ExistingNotificationChannel) {
            throw new UnexpectedTypeException($constraint, ExistingNotificationChannel::class);
        }

        if ($value === null) {
            return;
        }

        if (!$value instanceof Uuid) {
            throw new UnexpectedValueException($value, Uuid::class);
        }

        if ($this->channels->find($value) === null) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
