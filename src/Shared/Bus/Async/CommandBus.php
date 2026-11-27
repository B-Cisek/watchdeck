<?php

declare(strict_types=1);

namespace App\Shared\Bus\Async;

interface CommandBus
{
    public function dispatch(Command $command): void;
}
