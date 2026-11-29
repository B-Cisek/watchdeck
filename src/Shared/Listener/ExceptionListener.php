<?php

declare(strict_types=1);

namespace App\Shared\Listener;

use App\Shared\Exception\DomainException;
use App\Shared\Exception\NotFoundException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Exception\ValidationFailedException;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException as ValidatorValidationFailedException;

#[AsEventListener(event: KernelEvents::EXCEPTION, priority: -10)]
final readonly class ExceptionListener
{
    public function __construct(
        #[Autowire('%kernel.debug%')]
        private bool $debug,
    ) {}

    public function __invoke(ExceptionEvent $event): void
    {
        $request = $event->getRequest();

        if (!str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        $exception = $event->getThrowable();

        if ($this->isValidationException($exception)) {
            $response = $this->handleValidationException($exception);
            $event->setResponse($response);

            return;
        }

        if ($exception instanceof DomainException) {
            $response = $this->handleDomainException($exception);
            $event->setResponse($response);

            return;
        }

        if ($exception instanceof NotFoundException) {
            $response = $this->handleNotFoundException($exception);
            $event->setResponse($response);

            return;
        }

        if ($exception instanceof HttpExceptionInterface) {
            $response = $this->handleHttpException($exception);
            $event->setResponse($response);

            return;
        }

        $response = $this->handleGenericException($exception);
        $event->setResponse($response);
    }

    private function isValidationException(\Throwable $exception): bool
    {
        if ($exception instanceof UnprocessableEntityHttpException
            || $exception instanceof ValidationFailedException) {
            return true;
        }

        return false;
    }

    private function handleValidationException(\Throwable $exception): JsonResponse
    {
        $violations = $this->extractViolations($exception);

        // e.g. #[MapQueryParameter] throws a bare 422 without a violation list
        if ($violations === null) {
            return new JsonResponse(['message' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $errors = [];
        foreach ($violations as $violation) {
            $errors[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }

        return new JsonResponse(
            ['message' => 'Validation failed.', 'errors' => $errors],
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }

    /**
     * Messenger's validation middleware throws its exception directly;
     * #[MapRequestPayload] wraps the Validator one in an UnprocessableEntityHttpException.
     */
    private function extractViolations(\Throwable $exception): ?ConstraintViolationListInterface
    {
        if ($exception instanceof ValidationFailedException) {
            return $exception->getViolations();
        }

        $previous = $exception->getPrevious();
        if ($previous instanceof ValidatorValidationFailedException) {
            return $previous->getViolations();
        }

        return null;
    }

    private function handleDomainException(DomainException $exception): JsonResponse
    {
        $data = [
            'message' => $exception->getMessage(),
        ];

        $this->addStackTraceToResponse($data, $exception);

        return new JsonResponse($data, $exception->getHttpStatusCode());
    }

    private function handleNotFoundException(NotFoundException $exception): JsonResponse
    {
        $data = [
            'message' => $exception->getMessage(),
        ];

        $this->addStackTraceToResponse($data, $exception);

        return new JsonResponse($data, 404);
    }

    /**
     * Symfony's own messages name classes and routes (e.g. "No route found for ...",
     * "App\\Catalog\\Entity\\Service object not found by ..."), so the client only gets the status text.
     * Headers such as Allow (405), WWW-Authenticate (401) or Retry-After (503) are kept.
     */
    private function handleHttpException(HttpExceptionInterface $exception): JsonResponse
    {
        $statusCode = $exception->getStatusCode();

        $data = [
            'message' => Response::$statusTexts[$statusCode] ?? 'Error',
        ];

        $this->addStackTraceToResponse($data, $exception);

        return new JsonResponse($data, $statusCode, $exception->getHeaders());
    }

    private function handleGenericException(\Throwable $exception): JsonResponse
    {
        $data = [
            'message' => $this->isDebug()
                ? $exception->getMessage()
                : 'Internal server error',
        ];

        $this->addStackTraceToResponse($data, $exception);

        return new JsonResponse($data, 500);
    }


    /**
     * @param array<string, mixed> $data
     */
    private function addStackTraceToResponse(array &$data, \Throwable $exception): void
    {
        if ($this->isDebug()) {
            $data['trace'] = $this->getStackTrace($exception);
        }
    }

    private function isDebug(): bool
    {
        return $this->debug;
    }

    /**
     * @return array<string, mixed>
     */
    private function getStackTrace(\Throwable $exception): array
    {
        return [
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $exception->getTraceAsString(),
        ];
    }
}
