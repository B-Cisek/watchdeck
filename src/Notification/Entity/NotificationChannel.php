<?php

declare(strict_types=1);

namespace App\Notification\Entity;

use App\Notification\Enum\ChannelType;
use App\Notification\Repository\NotificationChannelRepository;
use App\Shared\Doctrine\TimestampTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: NotificationChannelRepository::class)]
#[ORM\Table(name: '`notification_channels`')]
class NotificationChannel
{
    use TimestampTrait;

    #[ORM\Column]
    private bool $enabled = true;

    /** @param array<string, mixed> $config its fields depend on the type */
    public function __construct(
        #[ORM\Id, ORM\Column(type: UuidType::NAME, unique: true)]
        private readonly Uuid $id,
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column(length: 20, enumType: ChannelType::class)]
        private ChannelType $type,
        #[ORM\Column(type: Types::JSONB)]
        private array $config,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function enable(): NotificationChannel
    {
        $this->enabled = true;

        return $this;
    }

    public function disable(): NotificationChannel
    {
        $this->enabled = false;

        return $this;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): NotificationChannel
    {
        $this->name = $name;

        return $this;
    }

    public function getType(): ChannelType
    {
        return $this->type;
    }

    public function setType(ChannelType $type): NotificationChannel
    {
        $this->type = $type;

        return $this;
    }

    /** @return array<string, mixed> */
    public function getConfig(): array
    {
        return $this->config;
    }

    /** @param array<string, mixed> $config */
    public function setConfig(array $config): NotificationChannel
    {
        $this->config = $config;

        return $this;
    }
}
