<?php

declare(strict_types=1);

namespace App\Catalog\Controller\Request;

final readonly class RenameServiceRequest
{
    public function __construct(
        /** Validated on the command. */
        public string $name,
    ) {}
}
