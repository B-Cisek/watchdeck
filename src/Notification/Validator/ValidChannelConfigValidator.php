<?php

declare(strict_types=1);

namespace App\Notification\Validator;

use App\Notification\Command\CreateNotificationChannel;
use App\Notification\Command\UpdateNotificationChannel;
use App\Notification\Config\ChannelConfigFactory;
use App\Shared\Validator\ConfigViolations;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class ValidChannelConfigValidator extends ConstraintValidator
{
    public function __construct(private readonly ChannelConfigFactory $configFactory) {}

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidChannelConfig) {
            throw new UnexpectedTypeException($constraint, ValidChannelConfig::class);
        }

        if (!$value instanceof CreateNotificationChannel && !$value instanceof UpdateNotificationChannel) {
            throw new UnexpectedValueException($value, CreateNotificationChannel::class.'|'.UpdateNotificationChannel::class);
        }

        ConfigViolations::add($this->context, fn () => $this->configFactory->create($value->type, $value->config), $value->config);
    }
}
