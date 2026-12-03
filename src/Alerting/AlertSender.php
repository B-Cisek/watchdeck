<?php

declare(strict_types=1);

namespace App\Alerting;

use App\Alerting\Entity\AlertRule;
use App\Notification\Command\SendToChannel;
use App\Notification\Message\NotificationMessage;
use App\Shared\Bus\Async\CommandBus;

final readonly class AlertSender
{
    public function __construct(private CommandBus $commandBus) {}

    /**
     * Marks the rule fired, then queues one SendToChannel per channel, so a failing channel is
     * retried on its own. A disabled channel is skipped by the handler.
     */
    public function send(AlertRule $rule, NotificationMessage $message, \DateTimeImmutable $now): void
    {
        $rule->fired($now);

        foreach ($rule->getChannels() as $channel) {
            $this->commandBus->dispatch(new SendToChannel($channel->getId(), $message));
        }
    }
}
