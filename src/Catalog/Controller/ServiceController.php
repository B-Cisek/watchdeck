<?php

declare(strict_types=1);

namespace App\Catalog\Controller;

use App\Catalog\Command\CreateService;
use App\Catalog\Command\DeleteService;
use App\Catalog\Command\RenameService;
use App\Catalog\Controller\Request\CreateServiceRequest;
use App\Catalog\Controller\Request\RenameServiceRequest;
use App\Catalog\Controller\Response\ServiceResponse;
use App\Catalog\Entity\Service;
use App\Catalog\Repository\ServiceRepository;
use App\Shared\Bus\Sync\CommandBus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[Route('/api/services', name: 'api_services_', format: 'json')]
final class ServiceController extends AbstractController
{
    public function __construct(
        private readonly CommandBus $commandBus,
        private readonly ServiceRepository $services,
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->json(array_map(ServiceResponse::fromEntity(...), $this->services->findAllWithGroup()));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(#[MapRequestPayload(acceptFormat: 'json')] CreateServiceRequest $request): JsonResponse
    {
        $id = Uuid::v7();

        $this->commandBus->dispatch(new CreateService(
            id: $id,
            name: $request->name,
            groupId: $request->groupId === null ? null : Uuid::fromString($request->groupId),
        ));

        return $this->json(ServiceResponse::fromEntity($this->services->find($id)), Response::HTTP_CREATED);
    }

    #[Route('/{id:service}', name: 'rename', requirements: ['id' => Requirement::UUID], methods: ['PATCH'])]
    public function rename(
        Service $service,
        #[MapRequestPayload(acceptFormat: 'json')]
        RenameServiceRequest $request,
    ): JsonResponse {
        $this->commandBus->dispatch(new RenameService($service->getId(), $request->name));

        return $this->json(ServiceResponse::fromEntity($service));
    }

    #[Route('/{id:service}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    public function delete(Service $service): Response
    {
        $this->commandBus->dispatch(new DeleteService($service->getId()));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
