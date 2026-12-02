<?php

declare(strict_types=1);

namespace App\Tests\Monitoring\Validator;

use App\Monitoring\Command\CreateCheck;
use App\Monitoring\Config\CheckConfigFactory;
use App\Monitoring\Enum\CheckType;
use App\Monitoring\Validator\ValidCheckConfig;
use App\Monitoring\Validator\ValidCheckConfigValidator;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * @internal
 *
 * @coversNothing
 *
 * @extends ConstraintValidatorTestCase<ValidCheckConfigValidator>
 */
final class ValidCheckConfigValidatorTest extends ConstraintValidatorTestCase
{
    public function test_every_message_of_a_field_is_reported(): void
    {
        $this->validate($this->command(['url' => 'x']), new ValidCheckConfig());

        $this->buildViolation('Too short.')
            ->atPath('property.path.config.url')
            ->setInvalidValue('x')
            ->buildNextViolation('Not a URL.')
            ->atPath('property.path.config.url')
            ->setInvalidValue('x')
            ->assertRaised()
        ;
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        // Config constraints that two messages break for the same field.
        $configValidator = $this->createStub(ValidatorInterface::class);
        $configValidator->method('validate')->willReturn(new ConstraintViolationList([
            new ConstraintViolation('Too short.', null, [], null, 'url', 'x'),
            new ConstraintViolation('Not a URL.', null, [], null, 'url', 'x'),
        ]));
        $denormalizer = new Serializer([new ObjectNormalizer(new ClassMetadataFactory(new AttributeLoader()))]);

        return new ValidCheckConfigValidator(new CheckConfigFactory($denormalizer, $configValidator));
    }

    /** @param array<string, mixed> $config */
    private function command(array $config): CreateCheck
    {
        return new CreateCheck(Uuid::v7(), Uuid::v7(), 'home', CheckType::HTTP, $config, 60, 5, true);
    }
}
