<?php

declare(strict_types=1);

namespace App\Alerting\Controller;

use App\Alerting\Command\CreateAlertRule;
use App\Alerting\Command\DeleteAlertRule;
use App\Alerting\Command\UpdateAlertRule;
use App\Alerting\Controller\Request\AlertRuleRequest;
use App\Alerting\Controller\Request\AlertRulesQuery;
use App\Alerting\Controller\Response\AlertRuleResponse;
use App\Alerting\Entity\AlertRule;
use App\Alerting\Repository\AlertRuleRepository;
use App\Catalog\Entity\Service;
use App\Shared\Bus\Sync\CommandBus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[Route('/api', name: 'api_alert_rules_', format: 'json')]
final class AlertRuleController extends AbstractController
{
    public function __construct(
        private readonly CommandBus $commandBus,
        private readonly AlertRuleRepository $rules,
    ) {}

    /** ?checkId= for the check modal, ?serviceId= for every rule of a service. */
    #[Route('/alert-rules', name: 'list', methods: ['GET'])]
    public function list(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        AlertRulesQuery $query = new AlertRulesQuery(),
    ): JsonResponse {
        return $this->json(array_map(
            AlertRuleResponse::fromEntity(...),
            $this->rules->findFiltered($query->serviceId, $query->checkId),
        ));
    }

    #[Route('/services/{id:service}/alert-rules', name: 'create', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function create(
        Service $service,
        #[MapRequestPayload(acceptFormat: 'json')]
        AlertRuleRequest $request,
    ): JsonResponse {
        $id = Uuid::v7();

        $this->commandBus->dispatch(new CreateAlertRule(
            id: $id,
            serviceId: $service->getId(),
            trigger: $request->trigger,
            config: $request->config,
            channelIds: $request->channelIds,
            checkId: $request->checkId,
            logSourceId: $request->logSourceId,
            cooldownSeconds: $request->cooldownSeconds,
            enabled: $request->enabled,
        ));

        return $this->json(AlertRuleResponse::fromEntity($this->rules->find($id)), Response::HTTP_CREATED);
    }

    #[Route('/alert-rules/{id:rule}', name: 'update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    public function update(
        AlertRule $rule,
        #[MapRequestPayload(acceptFormat: 'json')]
        AlertRuleRequest $request,
    ): JsonResponse {
        $this->commandBus->dispatch(new UpdateAlertRule(
            id: $rule->getId(),
            serviceId: $rule->getService()->getId(),
            trigger: $request->trigger,
            config: $request->config,
            channelIds: $request->channelIds,
            checkId: $request->checkId,
            logSourceId: $request->logSourceId,
            cooldownSeconds: $request->cooldownSeconds,
            enabled: $request->enabled,
        ));

        return $this->json(AlertRuleResponse::fromEntity($rule));
    }

    #[Route('/alert-rules/{id:rule}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    public function delete(AlertRule $rule): Response
    {
        $this->commandBus->dispatch(new DeleteAlertRule($rule->getId()));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
