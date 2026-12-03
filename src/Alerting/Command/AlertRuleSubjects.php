<?php

declare(strict_types=1);

namespace App\Alerting\Command;

use App\Logs\Entity\LogSource;
use App\Logs\Exception\LogSourceNotFound;
use App\Logs\Repository\LogSourceRepository;
use App\Monitoring\Entity\Check;
use App\Monitoring\Exception\CheckNotFound;
use App\Monitoring\Repository\CheckRepository;
use App\Notification\Entity\NotificationChannel;
use App\Notification\Exception\NotificationChannelNotFound;
use App\Notification\Repository\NotificationChannelRepository;
use Symfony\Component\Uid\Uuid;

/**
 * Loads what a rule command points at. The command is validated already, so a missing one was
 * deleted in the meantime.
 */
final readonly class AlertRuleSubjects
{
    public function __construct(
        private CheckRepository $checks,
        private LogSourceRepository $logSources,
        private NotificationChannelRepository $channels,
    ) {}

    public function check(?Uuid $id): ?Check
    {
        return $id === null ? null : ($this->checks->find($id) ?? throw new CheckNotFound($id));
    }

    public function logSource(?Uuid $id): ?LogSource
    {
        return $id === null ? null : ($this->logSources->find($id) ?? throw new LogSourceNotFound($id));
    }

    /**
     * @param list<Uuid> $ids
     *
     * @return list<NotificationChannel>
     */
    public function channels(array $ids): array
    {
        return array_map(
            fn (Uuid $id): NotificationChannel => $this->channels->find($id) ?? throw new NotificationChannelNotFound($id),
            $ids,
        );
    }
}
