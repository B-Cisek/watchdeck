<?php

declare(strict_types=1);

namespace App\Tests\Catalog\Command;

use App\Catalog\Command\CreateService;
use App\Catalog\Command\DeleteServiceGroup;
use App\Catalog\Command\RenameServiceGroup;
use App\Catalog\Entity\Service;
use App\Catalog\Exception\ServiceGroupNotFound;
use App\Shared\Bus\Sync\Command;
use App\Shared\Bus\Sync\CommandBus;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\ValidationFailedException;
use Symfony\Component\Uid\Uuid;

/**
 * The controllers resolve the group before dispatching, so these are reached by other callers only.
 *
 * @internal
 *
 * @coversNothing
 */
final class ServiceGroupNotFoundTest extends KernelTestCase
{
    /** @param \Closure(Uuid): Command $command */
    #[DataProvider('commandsOfUnknownGroup')]
    public function test_command_on_unknown_group_names_it(\Closure $command): void
    {
        $id = Uuid::v7();

        try {
            $this->dispatch($command($id));
            self::fail('Expected ServiceGroupNotFound.');
        } catch (ServiceGroupNotFound $e) {
            self::assertTrue($id->equals($e->groupId));
            self::assertSame('Service group not found.', $e->getMessage());
        }
    }

    /** @return iterable<string, array{\Closure(Uuid): Command}> */
    public static function commandsOfUnknownGroup(): iterable
    {
        yield 'rename' => [static fn (Uuid $id) => new RenameServiceGroup($id, 'production')];

        yield 'delete' => [static fn (Uuid $id) => new DeleteServiceGroup($id)];
    }

    /** #[ExistingServiceGroup] reports it as a violation before CreateServiceHandler runs. */
    public function test_service_in_unknown_group_is_a_violation_of_group_id(): void
    {
        try {
            $this->dispatch(new CreateService(Uuid::v7(), 'shop', Uuid::v7()));
            self::fail('Expected ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            $violations = $e->getViolations();
            self::assertCount(1, $violations);
            self::assertSame('groupId', $violations[0]->getPropertyPath());
            self::assertSame('Service group not found.', $violations[0]->getMessage());
        }

        self::assertSame(0, self::getContainer()->get(EntityManagerInterface::class)->getRepository(Service::class)->count());
    }

    private function dispatch(Command $command): void
    {
        self::getContainer()->get(CommandBus::class)->dispatch($command);
    }
}
