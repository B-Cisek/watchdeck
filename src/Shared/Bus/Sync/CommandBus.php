<?php

declare(strict_types=1);

namespace App\Shared\Bus\Sync;

interface CommandBus
{
    public function dispatch(Command $command): void;
}
