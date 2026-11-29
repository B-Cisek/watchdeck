<?php

declare(strict_types=1);

namespace App\Catalog\Command;

use App\Shared\Bus\Sync\Command;
use Symfony\Component\Uid\Uuid;

/** Its services stay, without a group (ON DELETE SET NULL). */
final readonly class DeleteServiceGroup implements Command
{
    public function __construct(public Uuid $id) {}
}
