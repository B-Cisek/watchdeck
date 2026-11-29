<?php

declare(strict_types=1);

namespace App\Authentication\Controller;

use App\Authentication\Command\ChangeEmail;
use App\Authentication\Command\ChangePassword;
use App\Authentication\Controller\Request\ChangeEmailRequest;
use App\Authentication\Controller\Request\ChangePasswordRequest;
use App\Authentication\Entity\User;
use App\Shared\Bus\Sync\CommandBus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/me', name: 'api_me', format: 'json')]
final class MeController extends AbstractController
{
    public function __construct(private readonly CommandBus $commandBus) {}

    #[Route('', name: '', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->payload($user));
    }

    #[Route('/password', name: '_password', methods: ['PUT'])]
    public function changePassword(
        #[CurrentUser]
        User $user,
        #[MapRequestPayload(acceptFormat: 'json')]
        ChangePasswordRequest $request,
    ): Response {
        $this->commandBus->dispatch(new ChangePassword($user->getId(), $request->newPassword));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/email', name: '_email', methods: ['PUT'])]
    public function changeEmail(
        #[CurrentUser]
        User $user,
        #[MapRequestPayload(acceptFormat: 'json')]
        ChangeEmailRequest $request,
    ): JsonResponse {
        $this->commandBus->dispatch(new ChangeEmail($user->getId(), $request->email));

        return $this->json($this->payload($user));
    }

    /** @return array{id: string, email: string, roles: list<string>} */
    private function payload(User $user): array
    {
        return [
            'id' => $user->getId()->toRfc4122(),
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
        ];
    }
}
