<?php

declare(strict_types=1);

namespace App\Logs\Exception;

use App\Shared\Exception\NotFoundException;
use Symfony\Component\Uid\Uuid;

final class LogSourceNotFound extends NotFoundException
{
    public function __construct(
        public readonly Uuid $logSourceId,
    ) {
        parent::__construct('Log source not found.');
    }
}
