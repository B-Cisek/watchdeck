<?php

declare(strict_types=1);

namespace App\Alerting\Evaluator;

use App\Alerting\Config\LogRegexConfig;
use App\Alerting\Enum\TriggerType;
use App\Alerting\Exception\LogMatchFailed;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(index: TriggerType::LOG_REGEX->value)]
final readonly class LogRegexEvaluator implements LogTriggerEvaluator
{
    public function matches(object $config, string $message): bool
    {
        \assert($config instanceof LogRegexConfig);

        // The pattern is validated on save; false here is a runtime failure such as the
        // backtracking limit on a pattern that backtracks badly on this line.
        $result = @preg_match($config->pattern, $message);

        if ($result === false) {
            throw new LogMatchFailed(preg_last_error_msg());
        }

        return $result === 1;
    }

    public function describe(object $config): string
    {
        \assert($config instanceof LogRegexConfig);

        return \sprintf('pasuje do %s', $config->pattern);
    }
}
