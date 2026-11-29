<?php

declare(strict_types=1);

namespace App\Authentication\Exception;

use App\Shared\Exception\DomainException;
use Symfony\Component\HttpFoundation\Response;

final class UserAlreadyExists extends DomainException
{
    public function __construct(
        public readonly string $email,
    ) {
        parent::__construct(sprintf('User "%s" already exists.', $email));
    }

    public function getHttpStatusCode(): int
    {
        return Response::HTTP_CONFLICT;
    }
}
