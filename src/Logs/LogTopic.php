<?php

declare(strict_types=1);

namespace App\Logs;

use App\Logs\Entity\LogSource;

/** The Mercure topic new lines of one log source are published to. The subscriber cookie grants the same string. */
final class LogTopic
{
    public static function of(LogSource $source): string
    {
        return 'log-sources/'.$source->getId()->toRfc4122();
    }
}
