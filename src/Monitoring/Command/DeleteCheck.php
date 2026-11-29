<?php

declare(strict_types=1);

namespace App\Monitoring\Command;

use App\Shared\Bus\Sync\Command;
use Symfony\Component\Uid\Uuid;

/** Its results go with it (ON DELETE CASCADE). */
final readonly class DeleteCheck implements Command
{
    public function __construct(public Uuid $id) {}
}
