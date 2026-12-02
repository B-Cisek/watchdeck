<?php

declare(strict_types=1);

namespace App\Notification\Controller;

use App\Notification\Command\CreateNotificationChannel;
use App\Notification\Command\DeleteNotificationChannel;
use App\Notification\Command\UpdateNotificationChannel;
use App\Notification\Controller\Request\NotificationChannelRequest;
use App\Notification\Controller\Response\NotificationChannelResponse;
use App\Notification\Entity\NotificationChannel;
use App\Notification\Repository\NotificationChannelRepository;
use App\Shared\Bus\Sync\CommandBus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[Route('/api/notification-channels', name: 'api_notification_channels_', format: 'json')]
final class NotificationChannelController extends AbstractController
{
    public function __construct(
        private readonly CommandBus $commandBus,
        private readonly NotificationChannelRepository $channels,
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->json(array_map(
            NotificationChannelResponse::fromEntity(...),
            $this->channels->findBy([], ['name' => 'ASC', 'id' => 'ASC']),
        ));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(#[MapRequestPayload(acceptFormat: 'json')] NotificationChannelRequest $request): JsonResponse
    {
        $id = Uuid::v7();

        $this->commandBus->dispatch(new CreateNotificationChannel(
            id: $id,
            name: $request->name,
            type: $request->type,
            config: $request->config,
            enabled: $request->enabled,
        ));

        return $this->json(NotificationChannelResponse::fromEntity($this->channels->find($id)), Response::HTTP_CREATED);
    }

    #[Route('/{id:channel}', name: 'update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    public function update(
        NotificationChannel $channel,
        #[MapRequestPayload(acceptFormat: 'json')]
        NotificationChannelRequest $request,
    ): JsonResponse {
        $this->commandBus->dispatch(new UpdateNotificationChannel(
            id: $channel->getId(),
            name: $request->name,
            type: $request->type,
            config: $request->config,
            enabled: $request->enabled,
        ));

        return $this->json(NotificationChannelResponse::fromEntity($channel));
    }

    #[Route('/{id:channel}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    public function delete(NotificationChannel $channel): Response
    {
        $this->commandBus->dispatch(new DeleteNotificationChannel($channel->getId()));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
