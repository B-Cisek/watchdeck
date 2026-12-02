<?php

declare(strict_types=1);

namespace App\Tests\Monitoring\Console;

use App\Monitoring\Event\CheckExecuted;
use App\Monitoring\Event\CheckStatusChanged;
use App\Monitoring\Message\RunCheck;
use App\Tests\Monitoring\DatabaseTestCase;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\RoutableMessageBus;

/**
 * app:checks:run as the scheduler worker runs it: a RunCommandMessage without a bus name,
 * which the worker hands to the default bus.
 *
 * @internal
 *
 * @coversNothing
 */
final class ScheduledChecksRunTest extends DatabaseTestCase
{
    public function test_a_tick_queues_checks_on_the_checks_transport_only(): void
    {
        $this->persistCheck(['url' => 'https://a.shop.com'], name: 'a');
        $this->persistCheck(['url' => 'https://b.shop.com'], name: 'b');

        $this->tick();

        self::assertSame([RunCheck::class, RunCheck::class], $this->sentTo('checks'));
        self::assertSame([], $this->sentTo('async'));
    }

    public function test_checks_worker_runs_the_check_and_queues_its_events_on_async(): void
    {
        $this->mockHttp(new MockHttpClient(new MockResponse('ok')));
        $this->persistCheck(['url' => 'https://a.shop.com']);

        $this->tick();
        $this->consume('checks');

        // A first success: pending -> up.
        self::assertSame([CheckExecuted::class, CheckStatusChanged::class], $this->sentTo('async'));
    }

    private function tick(): void
    {
        $bus = self::getContainer()->get('messenger.routable_message_bus');
        self::assertInstanceOf(RoutableMessageBus::class, $bus);
        $bus->dispatch(new Envelope(new RunCommandMessage('app:checks:run')));
    }

    /** @return list<class-string> */
    private function sentTo(string $transport): array
    {
        return array_map(
            static fn (Envelope $envelope): string => $envelope->getMessage()::class,
            $this->transport($transport)->getSent(),
        );
    }
}
