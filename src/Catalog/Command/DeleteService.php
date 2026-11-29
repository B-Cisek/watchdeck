<?php

declare(strict_types=1);

namespace App\Catalog\Command;

use App\Shared\Bus\Sync\Command;
use Symfony\Component\Uid\Uuid;

/** Its checks and their results go with it (ON DELETE CASCADE). */
final readonly class DeleteService implements Command
{
    public function __construct(public Uuid $id) {}
}
