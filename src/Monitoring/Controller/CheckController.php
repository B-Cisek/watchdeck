<?php

declare(strict_types=1);

namespace App\Monitoring\Controller;

use App\Catalog\Entity\Service;
use App\Monitoring\Command\CreateCheck;
use App\Monitoring\Command\DeleteCheck;
use App\Monitoring\Command\UpdateCheck;
use App\Monitoring\Controller\Request\CheckRequest;
use App\Monitoring\Controller\Request\CheckStatsQuery;
use App\Monitoring\Controller\Response\CheckResponse;
use App\Monitoring\Entity\Check;
use App\Monitoring\Repository\CheckRepository;
use App\Monitoring\Stats\CheckStatsProvider;
use App\Shared\Bus\Sync\CommandBus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[Route('/api', name: 'api_checks_', format: 'json')]
final class CheckController extends AbstractController
{
    public function __construct(
        private readonly CommandBus $commandBus,
        private readonly CheckRepository $checks,
        private readonly CheckStatsProvider $stats,
    ) {}

    #[Route('/checks', name: 'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->json(array_map(
            CheckResponse::fromEntity(...),
            $this->checks->findBy([], ['name' => 'ASC', 'id' => 'ASC']),
        ));
    }

    #[Route('/services/{id:service}/checks', name: 'create', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function create(
        Service $service,
        #[MapRequestPayload(acceptFormat: 'json')]
        CheckRequest $request,
    ): JsonResponse {
        $id = Uuid::v7();

        $this->commandBus->dispatch(new CreateCheck(
            id: $id,
            serviceId: $service->getId(),
            name: $request->name,
            type: $request->type,
            config: $request->config,
            intervalSeconds: $request->intervalSeconds,
            timeoutSeconds: $request->timeoutSeconds,
            enabled: $request->enabled,
        ));

        return $this->json(CheckResponse::fromEntity($this->checks->find($id)), Response::HTTP_CREATED);
    }

    #[Route('/checks/{id:check}', name: 'update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    public function update(
        Check $check,
        #[MapRequestPayload(acceptFormat: 'json')]
        CheckRequest $request,
    ): JsonResponse {
        $this->commandBus->dispatch(new UpdateCheck(
            id: $check->getId(),
            name: $request->name,
            type: $request->type,
            config: $request->config,
            intervalSeconds: $request->intervalSeconds,
            timeoutSeconds: $request->timeoutSeconds,
            enabled: $request->enabled,
        ));

        return $this->json(CheckResponse::fromEntity($check));
    }

    /** Uptime and response times in fixed-width buckets, for the uptime bar and the response time chart. */
    #[Route('/checks/{id:check}/stats', name: 'stats', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function stats(
        Check $check,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        CheckStatsQuery $query = new CheckStatsQuery(),
    ): JsonResponse {
        return $this->json($this->stats->forCheck($check, $query->range));
    }

    #[Route('/checks/{id:check}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    public function delete(Check $check): Response
    {
        $this->commandBus->dispatch(new DeleteCheck($check->getId()));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
