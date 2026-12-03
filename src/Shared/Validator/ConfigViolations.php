<?php

declare(strict_types=1);

namespace App\Shared\Validator;

use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerExceptionInterface;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\MissingConstructorArgumentsException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Turns the failure of a config factory (denormalize, then validate) into violations under
 * "config.<field>", for the class constraints that check a config whose fields depend on a type.
 */
final class ConfigViolations
{
    /**
     * @param callable(): mixed    $create builds the config, throwing as the config factories do
     * @param array<string, mixed> $config the raw config, for the invalid values
     */
    public static function add(ExecutionContextInterface $context, callable $create, array $config): void
    {
        foreach (self::messages($create) as $field => $messages) {
            foreach ($messages as $message) {
                $context->buildViolation($message)
                    ->atPath($field === '' ? 'config' : "config.{$field}")
                    ->setInvalidValue($field === '' ? $config : ($config[$field] ?? null))
                    ->addViolation()
                ;
            }
        }
    }

    /**
     * @param callable(): mixed $create
     *
     * @return array<array-key, list<string>> by config field, empty when the config is valid
     */
    private static function messages(callable $create): array
    {
        try {
            $create();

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
