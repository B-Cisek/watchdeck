<?php

declare(strict_types=1);

namespace App\Catalog\Validator;

use App\Catalog\Repository\ServiceGroupRepository;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class ExistingServiceGroupValidator extends ConstraintValidator
{
    public function __construct(private readonly ServiceGroupRepository $groups) {}

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ExistingServiceGroup) {
            throw new UnexpectedTypeException($constraint, ExistingServiceGroup::class);
        }

        if ($value === null) {
            return;
        }

        if (!$value instanceof Uuid) {
            throw new UnexpectedValueException($value, Uuid::class);
        }

        if ($this->groups->find($value) === null) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
