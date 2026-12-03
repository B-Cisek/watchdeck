<?php

declare(strict_types=1);

namespace App\Tests\Alerting\Config;

use App\Alerting\Config\CheckFailedConfig;
use App\Alerting\Config\CheckRecoveredConfig;
use App\Alerting\Config\LogContainsConfig;
use App\Alerting\Config\LogRegexConfig;
use App\Alerting\Enum\TriggerType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The configs as the rule's JSON is turned into them: denormalized the way CheckConfigFactory does, then validated.
 *
 * @internal
 *
 * @coversNothing
 */
final class AlertRuleConfigTest extends KernelTestCase
{
    private DenormalizerInterface $denormalizer;
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        $this->denormalizer = self::getContainer()->get(DenormalizerInterface::class);
        $this->validator = self::getContainer()->get(ValidatorInterface::class);
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('validConfigs')]
    public function test_valid_config(TriggerType $trigger, array $data, object $expected): void
    {
        $config = $this->denormalize($trigger, $data);

        self::assertEquals($expected, $config);
        self::assertSame([], $this->violatedFields($config));
    }

    /** @return iterable<string, array{TriggerType, array<string, mixed>, object}> */
    public static function validConfigs(): iterable
    {
        yield 'check failed, default' => [TriggerType::CHECK_FAILED, [], new CheckFailedConfig(3)];

        yield 'check failed' => [TriggerType::CHECK_FAILED, ['failures' => 5], new CheckFailedConfig(5)];

        yield 'check recovered, default' => [TriggerType::CHECK_RECOVERED, [], new CheckRecoveredConfig(1)];

        yield 'log contains, once' => [TriggerType::LOG_CONTAINS, ['text' => 'ERROR'], new LogContainsConfig('ERROR')];

        yield 'log contains, many in a window' => [
            TriggerType::LOG_CONTAINS,
            ['text' => 'timeout', 'caseSensitive' => true, 'occurrences' => 5, 'windowSeconds' => 600],
            new LogContainsConfig('timeout', true, 5, 600),
        ];

        yield 'log regex' => [TriggerType::LOG_REGEX, ['pattern' => '/HTTP\/1\.1" 5\d\d/i'], new LogRegexConfig('/HTTP\/1\.1" 5\d\d/i')];

        yield 'log regex, many in a window' => [
            TriggerType::LOG_REGEX,
            ['pattern' => '~error \d+~', 'occurrences' => 3, 'windowSeconds' => 60],
            new LogRegexConfig('~error \d+~', 3, 60),
        ];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('invalidConfigs')]
    public function test_invalid_value_is_reported_on_its_field(TriggerType $trigger, array $data, string $field): void
    {
        self::assertContains($field, $this->violatedFields($this->denormalize($trigger, $data)));
    }

    /** @return iterable<string, array{TriggerType, array<string, mixed>, string}> */
    public static function invalidConfigs(): iterable
    {
        yield 'no failures' => [TriggerType::CHECK_FAILED, ['failures' => 0], 'failures'];

        yield 'too many failures' => [TriggerType::CHECK_FAILED, ['failures' => 101], 'failures'];

        yield 'recovered after no failures' => [TriggerType::CHECK_RECOVERED, ['afterFailures' => 0], 'afterFailures'];

        yield 'empty text' => [TriggerType::LOG_CONTAINS, ['text' => ''], 'text'];

        yield 'text too long' => [TriggerType::LOG_CONTAINS, ['text' => str_repeat('a', 501)], 'text'];

        yield 'no occurrences' => [TriggerType::LOG_CONTAINS, ['text' => 'ERROR', 'occurrences' => 0], 'occurrences'];

        yield 'window too short' => [TriggerType::LOG_CONTAINS, ['text' => 'ERROR', 'windowSeconds' => 5], 'windowSeconds'];

        yield 'many occurrences without a window' => [TriggerType::LOG_CONTAINS, ['text' => 'ERROR', 'occurrences' => 3], 'windowSeconds'];

        yield 'regex, many occurrences without a window' => [TriggerType::LOG_REGEX, ['pattern' => '/error/', 'occurrences' => 3], 'windowSeconds'];

        yield 'empty pattern' => [TriggerType::LOG_REGEX, ['pattern' => ''], 'pattern'];

        yield 'regex without delimiters' => [TriggerType::LOG_REGEX, ['pattern' => 'error \d+'], 'pattern'];

        yield 'regex with an unclosed group' => [TriggerType::LOG_REGEX, ['pattern' => '/(error/'], 'pattern'];

        yield 'regex with an unknown flag' => [TriggerType::LOG_REGEX, ['pattern' => '/error/q'], 'pattern'];
    }

    public function test_empty_pattern_gets_one_error_only(): void
    {
        $violations = $this->violatedFields($this->denormalize(TriggerType::LOG_REGEX, ['pattern' => '']));

        self::assertSame(['pattern'], $violations);
    }

    /** @param array<string, mixed> $data */
    private function denormalize(TriggerType $trigger, array $data): object
    {
        return $this->denormalizer->denormalize($data, $trigger->configClass(), context: [
            AbstractNormalizer::ALLOW_EXTRA_ATTRIBUTES => false,
        ]);
    }

    /** @return list<string> */
    private function violatedFields(object $config): array
    {
        return array_map(
            static fn (ConstraintViolationInterface $violation): string => $violation->getPropertyPath(),
            iterator_to_array($this->validator->validate($config), false),
        );
    }
}
