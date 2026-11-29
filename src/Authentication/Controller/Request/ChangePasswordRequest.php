<?php

declare(strict_types=1);

namespace App\Authentication\Controller\Request;

use Symfony\Component\Security\Core\Validator\Constraints as SecurityAssert;

final readonly class ChangePasswordRequest
{
    public function __construct(
        #[\SensitiveParameter]
        #[SecurityAssert\UserPassword(message: 'Current password is invalid.')]
        public string $currentPassword,
        #[\SensitiveParameter]
        /** Validated on the command. */
        public string $newPassword,
    ) {}
}
