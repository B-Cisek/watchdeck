<?php

declare(strict_types=1);

namespace App\Logs\Event;

use App\Shared\Bus\Async\Event;
use Symfony\Component\Uid\Uuid;

/** Lines of one log source were stored. Ids only: the lines are in the database, and a batch can be large. */
final readonly class LogLinesIngested implements Event
{
    /** @param list<int> $lineIds the lines stored by this batch; a line sent again is left out */
    public function __construct(
        public Uuid $logSourceId,
        public Uuid $serviceId,
        public array $lineIds,
    ) {}
}
