<?php

declare(strict_types=1);

namespace App\Tests\Notification\Controller;

use App\Notification\Entity\NotificationChannel;
use App\Notification\Enum\ChannelType;
use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Uid\Uuid;

/**
 * @internal
 *
 * @coversNothing
 */
final class NotificationChannelControllerTest extends ApiTestCase
{
    private const string WEBHOOK = 'https://discord.com/api/webhooks/123456/abc-DEF_789';
    private const string UNKNOWN_ID = '01935e5c-0000-7000-8000-000000000000';

    #[TestWith(['GET', '/api/notification-channels'])]
    #[TestWith(['POST', '/api/notification-channels'])]
    #[TestWith(['PUT', '/api/notification-channels/'.self::UNKNOWN_ID])]
    #[TestWith(['DELETE', '/api/notification-channels/'.self::UNKNOWN_ID])]
    public function test_requires_authentication(string $method, string $url): void
    {
        $this->client->jsonRequest($method, $url, ['name' => 'me', 'type' => 'email', 'config' => ['address' => 'me@example.com']]);

        self::assertResponseStatusCodeSame(401);
    }

    public function test_creates_email_channel(): void
    {
        $this->logIn();

        $this->create(['name' => 'me', 'type' => 'email', 'config' => ['address' => 'me@example.com']]);

        self::assertResponseStatusCodeSame(201);
        $payload = $this->json();
        self::assertSame([
            'id' => $payload['id'],
            'name' => 'me',
            'type' => 'email',
            'config' => ['address' => 'me@example.com'],
            'enabled' => true,
        ], $payload);

        $this->entityManager->clear();
        $channel = $this->entityManager->find(NotificationChannel::class, Uuid::fromString($payload['id']));
        self::assertSame('me', $channel?->getName());
        self::assertSame(ChannelType::EMAIL, $channel->getType());
        self::assertSame(['address' => 'me@example.com'], $channel->getConfig());
        self::assertTrue($channel->isEnabled());
    }

    public function test_creates_disabled_discord_channel(): void
    {
        $this->logIn();

        $this->create(['name' => 'ops', 'type' => 'discord', 'config' => ['webhookUrl' => self::WEBHOOK], 'enabled' => false]);

        self::assertResponseStatusCodeSame(201);
        $payload = $this->json();
        self::assertSame('discord', $payload['type']);
        self::assertSame(['webhookUrl' => self::WEBHOOK], $payload['config']);
        self::assertFalse($payload['enabled']);

        $this->entityManager->clear();
        self::assertFalse($this->entityManager->find(NotificationChannel::class, Uuid::fromString($payload['id']))?->isEnabled());
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('invalidFields')]
    public function test_rejects_invalid_field(array $changes, string $propertyPath): void
    {
        $this->logIn();

        $this->create([
            ...['name' => 'me', 'type' => 'email', 'config' => ['address' => 'me@example.com']],
            ...$changes,
        ]);

        self::assertResponseStatusCodeSame(422);
        $errors = $this->json()['errors'];
        self::assertSame([$propertyPath], array_keys($errors));
        self::assertNotSame('', $errors[$propertyPath][0]);
        self::assertSame(0, $this->entityManager->getRepository(NotificationChannel::class)->count());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidFields(): iterable
    {
        yield 'whitespace name' => [['name' => '   '], 'name'];

        yield 'too long name' => [['name' => str_repeat('a', 101)], 'name'];

        yield 'unknown type' => [['type' => 'sms'], 'type'];

        yield 'config not an object' => [['config' => 'me@example.com'], 'config'];

        yield 'invalid email' => [['config' => ['address' => 'me']], 'config.address'];

        yield 'missing config value' => [['config' => []], 'config.address'];

        yield 'unknown config value' => [['config' => ['address' => 'me@example.com', 'cc' => 'x@example.com']], 'config.cc'];

        yield 'config value of wrong type' => [['config' => ['address' => 123]], 'config.address'];

        yield 'config of the other type' => [['type' => 'discord'], 'config.webhookUrl'];

        yield 'invalid webhook' => [['type' => 'discord', 'config' => ['webhookUrl' => 'https://evil.com/hook']], 'config.webhookUrl'];
    }

    public function test_lists_channels_by_name(): void
    {
        $this->logIn();
        $email = new NotificationChannel(Uuid::v7(), 'me', ChannelType::EMAIL, ['address' => 'me@example.com']);
        $discord = new NotificationChannel(Uuid::v7(), 'Alerts', ChannelType::DISCORD, ['webhookUrl' => self::WEBHOOK]);
        $discord->disable();
        $this->persist($email, $discord);
        $this->entityManager->clear();

        $this->client->request('GET', '/api/notification-channels');

        self::assertResponseIsSuccessful();
        self::assertSame([
            [
                'id' => $discord->getId()->toRfc4122(),
                'name' => 'Alerts',
                'type' => 'discord',
                'config' => ['webhookUrl' => self::WEBHOOK],
                'enabled' => false,
            ],
            [
                'id' => $email->getId()->toRfc4122(),
                'name' => 'me',
                'type' => 'email',
                'config' => ['address' => 'me@example.com'],
                'enabled' => true,
            ],
        ], $this->json());
    }

    public function test_updates_channel(): void
    {
        $this->logIn();
        $channel = $this->channel();

        $this->update($channel, ['name' => 'ops', 'type' => 'discord', 'config' => ['webhookUrl' => self::WEBHOOK]]);

        self::assertResponseIsSuccessful();
        self::assertSame([
            'id' => $channel->getId()->toRfc4122(),
            'name' => 'ops',
            'type' => 'discord',
            'config' => ['webhookUrl' => self::WEBHOOK],
            'enabled' => true,
        ], $this->json());

        $this->entityManager->clear();
        $saved = $this->entityManager->find(NotificationChannel::class, $channel->getId());
        self::assertSame('ops', $saved?->getName());
        self::assertSame(ChannelType::DISCORD, $saved->getType());
        self::assertSame(['webhookUrl' => self::WEBHOOK], $saved->getConfig());
    }

    public function test_update_disables_and_enables_channel(): void
    {
        $this->logIn();
        $channel = $this->channel();
        $body = ['name' => 'me', 'type' => 'email', 'config' => ['address' => 'me@example.com']];

        $this->update($channel, [...$body, 'enabled' => false]);

        self::assertResponseIsSuccessful();
        self::assertFalse($this->json()['enabled']);
        $this->entityManager->clear();
        self::assertFalse($this->entityManager->find(NotificationChannel::class, $channel->getId())?->isEnabled());

        // Left out, it is enabled again, like the rest of a replaced channel.
        $this->update($channel, $body);

        self::assertResponseIsSuccessful();
        self::assertTrue($this->json()['enabled']);
    }

    public function test_update_rejects_invalid_config_and_keeps_the_channel(): void
    {
        $this->logIn();
        $channel = $this->channel();

        $this->update($channel, ['name' => 'me', 'type' => 'discord', 'config' => ['address' => 'me@example.com']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['config.webhookUrl'], array_keys($this->json()['errors']));
        $this->entityManager->clear();
        $saved = $this->entityManager->find(NotificationChannel::class, $channel->getId());
        self::assertSame(ChannelType::EMAIL, $saved?->getType());
        self::assertSame(['address' => 'me@example.com'], $saved->getConfig());
    }

    #[TestWith([self::UNKNOWN_ID])]
    #[TestWith(['nope'])]
    public function test_update_of_unknown_channel_is_not_found(string $id): void
    {
        $this->logIn();

        $this->client->jsonRequest('PUT', "/api/notification-channels/{$id}", [
            'name' => 'me',
            'type' => 'email',
            'config' => ['address' => 'me@example.com'],
        ]);

        self::assertResponseStatusCodeSame(404);
    }

    public function test_deletes_channel(): void
    {
        $this->logIn();
        $channel = $this->channel();
        $other = $this->channel();
        $this->entityManager->clear();

        $this->client->request('DELETE', "/api/notification-channels/{$channel->getId()->toRfc4122()}");

        self::assertResponseStatusCodeSame(204);
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(NotificationChannel::class, $channel->getId()));
        self::assertNotNull($this->entityManager->find(NotificationChannel::class, $other->getId()));
    }

    #[TestWith([self::UNKNOWN_ID])]
    #[TestWith(['nope'])]
    public function test_delete_of_unknown_channel_is_not_found(string $id): void
    {
        $this->logIn();

        $this->client->request('DELETE', "/api/notification-channels/{$id}");

        self::assertResponseStatusCodeSame(404);
    }

    /** @param array<string, mixed> $body */
    private function create(array $body): void
    {
        $this->client->jsonRequest('POST', '/api/notification-channels', $body);
    }

    /** @param array<string, mixed> $body */
    private function update(NotificationChannel $channel, array $body): void
    {
        $this->client->jsonRequest('PUT', "/api/notification-channels/{$channel->getId()->toRfc4122()}", $body);
    }

    private function channel(): NotificationChannel
    {
        $channel = new NotificationChannel(Uuid::v7(), 'me', ChannelType::EMAIL, ['address' => 'me@example.com']);
        $this->persist($channel);

        return $channel;
    }
}
