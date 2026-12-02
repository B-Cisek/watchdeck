<?php

declare(strict_types=1);

namespace App\Tests\Notification\Command;

use App\Notification\Command\SendToChannel;
use App\Notification\Command\SendToChannelHandler;
use App\Notification\Entity\NotificationChannel;
use App\Notification\Enum\ChannelType;
use App\Notification\Message\NotificationMessage;
use App\Tests\Monitoring\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Notifier\Exception\TransportException;
use Symfony\Component\Uid\Uuid;

/**
 * @internal
 *
 * @coversNothing
 */
final class SendToChannelHandlerTest extends DatabaseTestCase
{
    private const string WEBHOOK = 'https://discord.com/api/webhooks/123456/abc-DEF_789';

    public function test_email_channel_gets_the_message(): void
    {
        $channel = $this->persistChannel(ChannelType::EMAIL, ['address' => 'client@shop.com']);

        $this->handler()($this->command($channel->getId()));

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'To', 'client@shop.com');
        self::assertEmailTextBodyContains($email, 'Od 2026-12-02 10:15:00');
    }

    public function test_discord_channel_posts_to_its_webhook(): void
    {
        $requests = [];
        $this->mockHttp(new MockHttpClient(function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = ['method' => $method, 'url' => $url, 'body' => $options['body']];

            return new MockResponse('', ['http_code' => 204]);
        }));
        $channel = $this->persistChannel(ChannelType::DISCORD, ['webhookUrl' => self::WEBHOOK]);

        $this->handler()($this->command($channel->getId()));

        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame(self::WEBHOOK, $requests[0]['url']);
        self::assertSame(
            ['content' => "**Shop / Homepage nie działa**\nOd 2026-12-02 10:15:00"],
            json_decode($requests[0]['body'], true),
        );
    }

    public function test_discord_failure_is_thrown_so_the_command_is_retried(): void
    {
        $this->mockHttp(new MockHttpClient(new MockResponse('{}', ['http_code' => 500])));
        $channel = $this->persistChannel(ChannelType::DISCORD, ['webhookUrl' => self::WEBHOOK]);

        $this->expectException(TransportException::class);

        $this->handler()($this->command($channel->getId()));
    }

    public function test_disabled_channel_gets_nothing(): void
    {
        $channel = $this->persistChannel(ChannelType::EMAIL, ['address' => 'client@shop.com']);
        $channel->disable();
        $this->entityManager->flush();

        $this->handler()($this->command($channel->getId()));

        self::assertEmailCount(0);
    }

    public function test_removed_channel_is_skipped_without_error(): void
    {
        $this->handler()($this->command(Uuid::v7()));

        self::assertEmailCount(0);
    }

    public function test_invalid_config_is_not_retried(): void
    {
        $channel = $this->persistChannel(ChannelType::EMAIL, ['address' => 'not-an-email']);

        $this->expectException(UnrecoverableMessageHandlingException::class);

        $this->handler()($this->command($channel->getId()));
    }

    /** @param array<string, mixed> $config */
    #[TestWith([['address' => 'client@shop.com', 'cc' => 'boss@shop.com']])]
    #[TestWith([[]])]
    #[TestWith([['address' => 123]])]
    public function test_config_that_does_not_fit_its_type_is_not_retried(array $config): void
    {
        $channel = $this->persistChannel(ChannelType::EMAIL, $config);

        $this->expectException(UnrecoverableMessageHandlingException::class);

        $this->handler()($this->command($channel->getId()));
    }

    /** The command goes through the async transport as JSON and must come back whole. */
    public function test_command_survives_the_queue_serializer(): void
    {
        $serializer = self::getContainer()->get('messenger.transport.symfony_serializer');
        self::assertInstanceOf(SerializerInterface::class, $serializer);
        $command = $this->command(Uuid::v7());

        $decoded = $serializer->decode($serializer->encode(new Envelope($command)))->getMessage();

        self::assertEquals($command, $decoded);
    }

    private function handler(): SendToChannelHandler
    {
        return self::getContainer()->get(SendToChannelHandler::class);
    }

    private function command(Uuid $channelId): SendToChannel
    {
        return new SendToChannel($channelId, new NotificationMessage('Shop / Homepage nie działa', 'Od 2026-12-02 10:15:00'));
    }

    /** @param array<string, mixed> $config */
    private function persistChannel(ChannelType $type, array $config): NotificationChannel
    {
        $channel = new NotificationChannel(Uuid::v7(), 'channel', $type, $config);
        $this->entityManager->persist($channel);
        $this->entityManager->flush();

        return $channel;
    }
}
