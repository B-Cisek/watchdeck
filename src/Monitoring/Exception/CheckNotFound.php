<?php

declare(strict_types=1);

namespace App\Monitoring\Exception;

use App\Shared\Exception\NotFoundException;
use Symfony\Component\Uid\Uuid;

final class CheckNotFound extends NotFoundException
{
    public function __construct(
        public readonly Uuid $checkId,
    ) {
        parent::__construct('Check not found.');
    }
}
