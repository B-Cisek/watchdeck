<?php

declare(strict_types=1);

namespace App\Catalog\Exception;

use App\Shared\Exception\NotFoundException;
use Symfony\Component\Uid\Uuid;

final class ServiceNotFound extends NotFoundException
{
    public function __construct(
        public readonly Uuid $serviceId,
    ) {
        parent::__construct('Service not found.');
    }
}
