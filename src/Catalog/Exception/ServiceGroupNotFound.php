<?php

declare(strict_types=1);

namespace App\Catalog\Exception;

use App\Shared\Exception\NotFoundException;
use Symfony\Component\Uid\Uuid;

final class ServiceGroupNotFound extends NotFoundException
{
    public function __construct(
        public readonly Uuid $groupId,
    ) {
        parent::__construct('Service group not found.');
    }
}
