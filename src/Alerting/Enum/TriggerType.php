<?php

declare(strict_types=1);

namespace App\Alerting\Enum;

use App\Alerting\Config\CheckFailedConfig;
use App\Alerting\Config\CheckRecoveredConfig;
use App\Alerting\Config\LogContainsConfig;
use App\Alerting\Config\LogRegexConfig;

/**
 * A new trigger is a case here, its config class and an evaluator tagged with its value.
 */
enum TriggerType: string
{
    /** The check failed this many times in a row. */
    case CHECK_FAILED = 'check_failed';

    /** The first success after at least this many failures in a row. */
    case CHECK_RECOVERED = 'check_recovered';

    /** A log line contains the text. */
    case LOG_CONTAINS = 'log_contains';

    /** A log line matches the regex. */
    case LOG_REGEX = 'log_regex';

    /** Follows from the trigger, so it is not stored and cannot disagree with it. */
    public function scope(): RuleScope
    {
        return match ($this) {
            self::CHECK_FAILED, self::CHECK_RECOVERED => RuleScope::CHECK,
            self::LOG_CONTAINS, self::LOG_REGEX => RuleScope::CONTAINER,
        };
    }

    /** @return class-string */
    public function configClass(): string
    {
        return match ($this) {
            self::CHECK_FAILED => CheckFailedConfig::class,
            self::CHECK_RECOVERED => CheckRecoveredConfig::class,
            self::LOG_CONTAINS => LogContainsConfig::class,
            self::LOG_REGEX => LogRegexConfig::class,
        };
    }
}
