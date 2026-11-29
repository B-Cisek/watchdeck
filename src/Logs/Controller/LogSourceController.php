<?php

declare(strict_types=1);

namespace App\Logs\Controller;

use App\Catalog\Entity\Service;
use App\Logs\Controller\Query\LogLinesQuery;
use App\Logs\Controller\Request\AddLogSourceRequest;
use App\Logs\Controller\Response\AddedLogSourceResponse;
use App\Logs\Controller\Response\LogLineResponse;
use App\Logs\Controller\Response\LogSourceResponse;
use App\Logs\Entity\LogSource;
use App\Logs\LogSourceCreator;
use App\Logs\LogTopic;
use App\Logs\Repository\LogLineRepository;
use App\Logs\Repository\LogSourceRepository;
use App\Logs\Vector\VectorConfigGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\Discovery;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api', name: 'api_log_sources_', format: 'json')]
final class LogSourceController extends AbstractController
{
    #[Route('/services/{id:service}/log-sources', name: 'list', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function list(Service $service, LogSourceRepository $sources): JsonResponse
    {
        return $this->json(array_map(LogSourceResponse::fromEntity(...), $sources->findOfService($service)));
    }

    /**
     * The newest lines of one container, oldest first; "before" pages back to older ones.
     * Also lets the browser subscribe to the container's new lines: the cookie grants its Mercure topic
     * and the Link header names the hub.
     */
    #[Route('/log-sources/{id:source}/logs', name: 'source_logs', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function sourceLogs(
        LogSource $source,
        Request $request,
        LogLineRepository $lines,
        Authorization $authorization,
        Discovery $discovery,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        LogLinesQuery $query = new LogLinesQuery(),
    ): JsonResponse {
        $authorization->setCookie($request, [LogTopic::of($source)]);
        $discovery->addLink($request);

        return $this->json(array_map(LogLineResponse::fromEntity(...), $lines->findLatestOfSource($source, $query)));
    }

    /** "Add logs" on a service: returns the Vector config file, with the source's token, to put on the container's server. */
    #[Route('/services/{id:service}/log-sources', name: 'create', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function create(
        Service $service,
        #[MapRequestPayload(acceptFormat: 'json')]
        AddLogSourceRequest $request,
        LogSourceCreator $creator,
        VectorConfigGenerator $vector,
    ): JsonResponse {
        $created = $creator->create($service, $request);

        return $this->json(
            new AddedLogSourceResponse(LogSourceResponse::fromEntity($created->source), $vector->generate($created->source, $created->token)),
            Response::HTTP_CREATED,
        );
    }
}
