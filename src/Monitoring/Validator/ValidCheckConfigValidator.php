<?php

declare(strict_types=1);

namespace App\Monitoring\Validator;

use App\Monitoring\Command\CreateCheck;
use App\Monitoring\Command\UpdateCheck;
use App\Monitoring\Config\CheckConfigFactory;
use App\Shared\Validator\ConfigViolations;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class ValidCheckConfigValidator extends ConstraintValidator
{
    public function __construct(private readonly CheckConfigFactory $configFactory) {}

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidCheckConfig) {
            throw new UnexpectedTypeException($constraint, ValidCheckConfig::class);
        }

        if (!$value instanceof CreateCheck && !$value instanceof UpdateCheck) {
            throw new UnexpectedValueException($value, CreateCheck::class.'|'.UpdateCheck::class);
        }

        ConfigViolations::add($this->context, fn () => $this->configFactory->create($value->type, $value->config), $value->config);
    }
}
