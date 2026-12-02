<?php

declare(strict_types=1);

namespace App\Notification\Validator;

use App\Notification\Command\CreateNotificationChannel;
use App\Notification\Command\UpdateNotificationChannel;
use App\Notification\Config\ChannelConfigFactory;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerExceptionInterface;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\MissingConstructorArgumentsException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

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

        foreach ($this->messages($value) as $field => $messages) {
            foreach ($messages as $message) {
                $this->context->buildViolation($message)
                    ->atPath($field === '' ? 'config' : "config.{$field}")
                    ->setInvalidValue($field === '' ? $value->config : ($value->config[$field] ?? null))
                    ->addViolation()
                ;
            }
        }
    }

    /** @return array<array-key, list<string>> by config field, empty when the config is valid */
    private function messages(CreateNotificationChannel|UpdateNotificationChannel $command): array
    {
        try {
            $this->configFactory->create($command->type, $command->config);

            return [];
        } catch (ValidationFailedException $e) {
            $messages = [];
            foreach ($e->getViolations() as $violation) {
                $messages[$violation->getPropertyPath()][] = (string) $violation->getMessage();
            }

            return $messages;
        } catch (MissingConstructorArgumentsException $e) {
            return array_fill_keys($e->getMissingConstructorArguments(), ['This value should not be blank.']);
        } catch (ExtraAttributesException $e) {
            return array_fill_keys($e->getExtraAttributes(), ['This field was not expected.']);
        } catch (NotNormalizableValueException $e) {
            return [
                (string) $e->getPath() => [\sprintf('This value should be of type %s.', implode('|', $e->getExpectedTypes() ?? ['unknown']))],
            ];
        } catch (SerializerExceptionInterface) {
            // any other denormalization failure: report on the config as a whole ('' maps to "config")
            return ['' => ['This value is not a valid configuration.']];
        }
    }
}
