<?php

declare(strict_types=1);

namespace App\Notification\Config;

use App\Notification\Enum\ChannelType;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class ChannelConfigFactory
{
    public function __construct(
        private DenormalizerInterface $denormalizer,
        private ValidatorInterface $validator,
    ) {}

    /**
     * @param array<string, mixed> $data
     *
     * @throws SerializerException       when a field is missing, unknown or of the wrong type
     * @throws ValidationFailedException when a value breaks a constraint
     */
    public function create(ChannelType $type, array $data): object
    {
        $config = $this->denormalizer->denormalize($data, $type->configClass(), context: [
            AbstractNormalizer::ALLOW_EXTRA_ATTRIBUTES => false,
        ]);

        $violations = $this->validator->validate($config);

        if (count($violations) > 0) {
            throw new ValidationFailedException($config, $violations);
        }

        return $config;
    }
}
