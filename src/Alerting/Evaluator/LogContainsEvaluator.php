<?php

declare(strict_types=1);

namespace App\Alerting\Evaluator;

use App\Alerting\Config\LogContainsConfig;
use App\Alerting\Enum\TriggerType;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(index: TriggerType::LOG_CONTAINS->value)]
final readonly class LogContainsEvaluator implements LogTriggerEvaluator
{
    public function matches(object $config, string $message): bool
    {
        \assert($config instanceof LogContainsConfig);

        return $config->caseSensitive
            ? str_contains($message, $config->text)
            : mb_stripos($message, $config->text) !== false;
    }

    public function describe(object $config): string
    {
        \assert($config instanceof LogContainsConfig);

        return \sprintf('zawiera „%s”', $config->text);
    }
}
