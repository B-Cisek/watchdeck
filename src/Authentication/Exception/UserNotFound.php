<?php

declare(strict_types=1);

namespace App\Authentication\Exception;

use App\Shared\Exception\NotFoundException;
use Symfony\Component\Uid\Uuid;

final class UserNotFound extends NotFoundException
{
    public function __construct(
        public readonly Uuid $userId,
    ) {
        parent::__construct('User not found.');
    }
}
