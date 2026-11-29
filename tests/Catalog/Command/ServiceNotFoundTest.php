<?php

declare(strict_types=1);

namespace App\Tests\Catalog\Command;

use App\Catalog\Command\DeleteService;
use App\Catalog\Command\RenameService;
use App\Catalog\Exception\ServiceNotFound;
use App\Shared\Bus\Sync\Command;
use App\Shared\Bus\Sync\CommandBus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The controllers resolve the service before dispatching, so these are reached by other callers only.
 *
 * @internal
 *
 * @coversNothing
 */
final class ServiceNotFoundTest extends KernelTestCase
{
    /** @param \Closure(Uuid): Command $command */
    #[DataProvider('commandsOfUnknownService')]
    public function test_command_on_unknown_service_names_it(\Closure $command): void
    {
        $id = Uuid::v7();

        try {
            self::getContainer()->get(CommandBus::class)->dispatch($command($id));
            self::fail('Expected ServiceNotFound.');
        } catch (ServiceNotFound $e) {
            self::assertTrue($id->equals($e->serviceId));
            self::assertSame('Service not found.', $e->getMessage());
        }
    }

    /** @return iterable<string, array{\Closure(Uuid): Command}> */
    public static function commandsOfUnknownService(): iterable
    {
        yield 'rename' => [static fn (Uuid $id) => new RenameService($id, 'shop')];

        yield 'delete' => [static fn (Uuid $id) => new DeleteService($id)];
    }
}
