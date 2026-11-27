<?php

declare(strict_types=1);

namespace App\Shared\Bus;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Implementations handle the command type-hinted in __invoke(). */
#[AutoconfigureTag('messenger.message_handler')]
interface CommandHandler {}
