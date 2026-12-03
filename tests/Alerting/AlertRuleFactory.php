<?php

declare(strict_types=1);

namespace App\Tests\Alerting;

use App\Alerting\Entity\AlertRule;
use App\Alerting\Enum\TriggerType;
use App\Catalog\Entity\Service;
use App\Logs\Entity\LogSource;
use App\Monitoring\Entity\Check;
use App\Monitoring\Enum\CheckType;
use App\Notification\Entity\NotificationChannel;
use App\Notification\Enum\ChannelType;
use Symfony\Component\Uid\Uuid;

final class AlertRuleFactory
{
    public static function service(string $name = 'shop'): Service
    {
        return new Service(Uuid::v7(), $name);
    }

    public static function check(Service $service): Check
    {
        return new Check(Uuid::v7(), $service, 'health', CheckType::HTTP, ['url' => 'https://shop.com']);
    }

    public static function logSource(Service $service, string $containerName = 'shop-app'): LogSource
    {
        return new LogSource(Uuid::v7(), $service, $containerName, hash('sha256', $containerName));
    }

    public static function channel(string $name = 'ops'): NotificationChannel
    {
        return new NotificationChannel(Uuid::v7(), $name, ChannelType::EMAIL, ['address' => 'ops@shop.com']);
    }

    /** @param null|list<NotificationChannel> $channels */
    public static function checkFailed(?Check $check = null, ?array $channels = null, int $failures = 3): AlertRule
    {
        $check ??= self::check(self::service());

        return new AlertRule(
            Uuid::v7(),
            $check->getService(),
            TriggerType::CHECK_FAILED,
            ['failures' => $failures],
            $channels ?? [self::channel()],
            check: $check,
        );
    }

    /** @param array<string, mixed> $config */
    public static function logContains(
        ?Service $service = null,
        ?LogSource $logSource = null,
        array $config = ['text' => 'ERROR'],
        int $cooldownSeconds = 0,
    ): AlertRule {
        $service ??= $logSource?->getService() ?? self::service();

        return new AlertRule(
            Uuid::v7(),
            $service,
            TriggerType::LOG_CONTAINS,
            $config,
            [self::channel()],
            logSource: $logSource,
            cooldownSeconds: $cooldownSeconds,
        );
    }
}
