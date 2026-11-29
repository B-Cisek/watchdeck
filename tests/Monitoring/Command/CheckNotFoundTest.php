<?php

declare(strict_types=1);

namespace App\Tests\Monitoring\Command;

use App\Catalog\Exception\ServiceNotFound;
use App\Monitoring\Command\CreateCheck;
use App\Monitoring\Command\DeleteCheck;
use App\Monitoring\Command\UpdateCheck;
use App\Monitoring\Entity\Check;
use App\Monitoring\Enum\CheckType;
use App\Monitoring\Exception\CheckNotFound;
use App\Shared\Bus\Sync\Command;
use App\Shared\Bus\Sync\CommandBus;
use App\Tests\Monitoring\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Uid\Uuid;

/**
 * The controllers resolve the service and the check before dispatching, so these are reached by other callers only.
 *
 * @internal
 *
 * @coversNothing
 */
final class CheckNotFoundTest extends DatabaseTestCase
{
    /** @param \Closure(Uuid): Command $command */
    #[DataProvider('commandsOfUnknownCheck')]
    public function test_command_on_unknown_check_names_it(\Closure $command): void
    {
        $id = Uuid::v7();

        try {
            $this->dispatch($command($id));
            self::fail('Expected CheckNotFound.');
        } catch (CheckNotFound $e) {
            self::assertTrue($id->equals($e->checkId));
            self::assertSame('Check not found.', $e->getMessage());
        }
    }

    /** @return iterable<string, array{\Closure(Uuid): Command}> */
    public static function commandsOfUnknownCheck(): iterable
    {
        yield 'update' => [static fn (Uuid $id) => new UpdateCheck(
            id: $id,
            name: 'home',
            type: CheckType::HTTP,
            config: ['url' => 'https://shop.com'],
            intervalSeconds: 60,
            timeoutSeconds: 5,
            enabled: true,
        )];

        yield 'delete' => [static fn (Uuid $id) => new DeleteCheck($id)];
    }

    public function test_check_of_unknown_service_is_not_created(): void
    {
        $serviceId = Uuid::v7();

        try {
            $this->dispatch(new CreateCheck(
                id: Uuid::v7(),
                serviceId: $serviceId,
                name: 'home',
                type: CheckType::HTTP,
                config: ['url' => 'https://shop.com'],
                intervalSeconds: 60,
                timeoutSeconds: 5,
                enabled: true,
            ));
            self::fail('Expected ServiceNotFound.');
        } catch (ServiceNotFound $e) {
            self::assertTrue($serviceId->equals($e->serviceId));
        }

        self::assertSame(0, $this->entityManager->getRepository(Check::class)->count());
    }

    private function dispatch(Command $command): void
    {
        self::getContainer()->get(CommandBus::class)->dispatch($command);
    }
}
