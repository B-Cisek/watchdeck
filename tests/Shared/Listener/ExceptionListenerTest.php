<?php

declare(strict_types=1);

namespace App\Tests\Shared\Listener;

use App\Authentication\Exception\UserAlreadyExists;
use App\Catalog\Exception\ServiceGroupNotFound;
use App\Catalog\Exception\ServiceNotFound;
use App\Monitoring\Exception\CheckNotFound;
use App\Shared\Exception\NotFoundException;
use App\Shared\Listener\ExceptionListener;
use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Every way an API request can fail answers {"message"}, plus "errors" for validation.
 *
 * @internal
 *
 * @coversNothing
 */
final class ExceptionListenerTest extends ApiTestCase
{
    public function test_unauthenticated_request(): void
    {
        $this->client->jsonRequest('GET', '/api/services');

        $this->assertError(401, 'Unauthorized');
    }

    public function test_failed_login_explains_why(): void
    {
        $this->client->jsonRequest('POST', '/api/login', ['email' => 'nobody@example.com', 'password' => 'wrong']);

        $this->assertError(401, 'Invalid credentials.');
    }

    /** Symfony's own messages name classes and routes: the client only gets the status text. */
    #[DataProvider('symfonyErrors')]
    public function test_symfony_errors_keep_their_internals(string $method, string $uri, int $status, string $message): void
    {
        $this->logIn();

        $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json'], content: '{bad');

        $this->assertError($status, $message);
    }

    /** @return iterable<string, array{string, string, int, string}> */
    public static function symfonyErrors(): iterable
    {
        yield 'unknown route' => ['GET', '/api/nope', 404, 'Not Found'];

        yield 'unknown entity' => ['DELETE', '/api/services/01935e5c-0000-7000-8000-000000000000', 404, 'Not Found'];

        yield 'malformed json' => ['POST', '/api/services', 400, 'Bad Request'];
    }

    public function test_method_not_allowed_keeps_the_allow_header(): void
    {
        $this->logIn();

        $this->client->jsonRequest('PUT', '/api/services');

        $this->assertError(405, 'Method Not Allowed');
        self::assertResponseHeaderSame('Allow', 'GET, POST');
    }

    /** POST /api/services checks the group id's format on the request payload, the name's rules on the command. */
    public function test_command_violation_reads_like_a_request_payload_violation(): void
    {
        $this->logIn();

        $this->client->jsonRequest('POST', '/api/services', ['name' => 'shop', 'groupId' => 'nope']);
        $this->assertError(422, 'Validation failed.', ['groupId' => ['This is not a valid UUID.']]);

        $this->client->jsonRequest('POST', '/api/services', ['name' => '   ']);
        $this->assertError(422, 'Validation failed.', ['name' => ['This value should not be blank.']]);
    }

    public function test_server_error_hides_its_message_without_debug(): void
    {
        $response = $this->handle(new \RuntimeException('SQLSTATE[08006] password authentication failed'));

        self::assertSame(500, $response->getStatusCode());
        self::assertSame(['message' => 'Internal server error'], json_decode((string) $response->getContent(), true));
    }

    /** A DomainException carries its own status and a message meant for the client. */
    public function test_own_client_error_shows_its_message(): void
    {
        $response = $this->handle(new UserAlreadyExists('bartek@example.com'));

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['message' => 'User "bartek@example.com" already exists.'], json_decode((string) $response->getContent(), true));
    }

    /** Unlike Symfony's 404s, ours name what is missing. */
    #[DataProvider('ownNotFound')]
    public function test_own_not_found_shows_its_message(NotFoundException $exception, string $message): void
    {
        $response = $this->handle($exception);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame(['message' => $message], json_decode((string) $response->getContent(), true));
    }

    /** @return iterable<string, array{NotFoundException, string}> */
    public static function ownNotFound(): iterable
    {
        yield 'service' => [new ServiceNotFound(Uuid::v7()), 'Service not found.'];

        yield 'service group' => [new ServiceGroupNotFound(Uuid::v7()), 'Service group not found.'];

        yield 'check' => [new CheckNotFound(Uuid::v7()), 'Check not found.'];
    }

    /** @param null|array<string, list<string>> $errors */
    private function assertError(int $status, string $message, ?array $errors = null): void
    {
        self::assertResponseStatusCodeSame($status);

        $body = $this->json();
        unset($body['trace']); // added in dev and test only
        self::assertSame(['message' => $message] + ($errors === null ? [] : ['errors' => $errors]), $body);
    }

    /** Straight through the listener, without debug as in production. */
    private function handle(\Throwable $exception): Response
    {
        $event = new ExceptionEvent(self::$kernel, Request::create('/api/services'), HttpKernelInterface::MAIN_REQUEST, $exception);
        new ExceptionListener(debug: false)($event);

        return $event->getResponse();
    }
}
