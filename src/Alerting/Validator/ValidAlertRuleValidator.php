<?php

declare(strict_types=1);

namespace App\Alerting\Validator;

use App\Alerting\Command\CreateAlertRule;
use App\Alerting\Command\UpdateAlertRule;
use App\Alerting\Config\AlertRuleConfigFactory;
use App\Alerting\Enum\RuleScope;
use App\Logs\Repository\LogSourceRepository;
use App\Monitoring\Repository\CheckRepository;
use App\Shared\Validator\ConfigViolations;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class ValidAlertRuleValidator extends ConstraintValidator
{
    public function __construct(
        private readonly AlertRuleConfigFactory $configFactory,
        private readonly CheckRepository $checks,
        private readonly LogSourceRepository $logSources,
    ) {}

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidAlertRule) {
            throw new UnexpectedTypeException($constraint, ValidAlertRule::class);
        }

        if (!$value instanceof CreateAlertRule && !$value instanceof UpdateAlertRule) {
            throw new UnexpectedValueException($value, CreateAlertRule::class.'|'.UpdateAlertRule::class);
        }

        ConfigViolations::add($this->context, fn () => $this->configFactory->create($value->trigger, $value->config), $value->config);

        match ($value->trigger->scope()) {
            RuleScope::CHECK => $this->validateCheckSubject($value, $constraint),
            RuleScope::CONTAINER => $this->validateContainerSubject($value, $constraint),
        };
    }

    private function validateCheckSubject(CreateAlertRule|UpdateAlertRule $command, ValidAlertRule $constraint): void
    {
        if ($command->logSourceId !== null) {
            $this->violation($constraint->notAllowed, 'logSourceId', $command->logSourceId);
        }

        if ($command->checkId === null) {
            $this->violation($constraint->required, 'checkId', null);

            return;
        }

        // A check of another service is reported as missing: from this service it is.
        $check = $this->checks->find($command->checkId);
        if ($check === null || !$check->getService()->getId()->equals($command->serviceId)) {
            $this->violation($constraint->checkNotFound, 'checkId', $command->checkId);
        }
    }

    private function validateContainerSubject(CreateAlertRule|UpdateAlertRule $command, ValidAlertRule $constraint): void
    {
        if ($command->checkId !== null) {
            $this->violation($constraint->notAllowed, 'checkId', $command->checkId);
        }

        // None: every container of the service.
        if ($command->logSourceId === null) {
            return;
        }

        $logSource = $this->logSources->find($command->logSourceId);
        if ($logSource === null || !$logSource->getService()->getId()->equals($command->serviceId)) {
            $this->violation($constraint->logSourceNotFound, 'logSourceId', $command->logSourceId);
        }
    }

    private function violation(string $message, string $path, ?Uuid $invalidValue): void
    {
        $this->context->buildViolation($message)
            ->atPath($path)
            ->setInvalidValue($invalidValue)
            ->addViolation()
        ;
    }
}
