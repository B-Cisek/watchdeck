<?php

declare(strict_types=1);

namespace App\Tests\Notification\Validator;

use App\Notification\Command\CreateNotificationChannel;
use App\Notification\Config\ChannelConfigFactory;
use App\Notification\Enum\ChannelType;
use App\Notification\Validator\ValidChannelConfig;
use App\Notification\Validator\ValidChannelConfigValidator;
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
 * @extends ConstraintValidatorTestCase<ValidChannelConfigValidator>
 */
final class ValidChannelConfigValidatorTest extends ConstraintValidatorTestCase
{
    public function test_every_message_of_a_field_is_reported(): void
    {
        $this->validate($this->command(['address' => 'x']), new ValidChannelConfig());

        $this->buildViolation('Too short.')
            ->atPath('property.path.config.address')
            ->setInvalidValue('x')
            ->buildNextViolation('Not an email.')
            ->atPath('property.path.config.address')
            ->setInvalidValue('x')
            ->assertRaised()
        ;
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        // Config constraints that two messages break for the same field.
        $configValidator = $this->createStub(ValidatorInterface::class);
        $configValidator->method('validate')->willReturn(new ConstraintViolationList([
            new ConstraintViolation('Too short.', null, [], null, 'address', 'x'),
            new ConstraintViolation('Not an email.', null, [], null, 'address', 'x'),
        ]));

        $denormalizer = new Serializer([new ObjectNormalizer(new ClassMetadataFactory(new AttributeLoader()))]);

        return new ValidChannelConfigValidator(new ChannelConfigFactory($denormalizer, $configValidator));
    }

    /** @param array<string, mixed> $config */
    private function command(array $config): CreateNotificationChannel
    {
        return new CreateNotificationChannel(Uuid::v7(), 'me', ChannelType::EMAIL, $config, true);
    }
}
