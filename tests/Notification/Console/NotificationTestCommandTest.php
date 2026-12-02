<?php

declare(strict_types=1);

namespace App\Tests\Notification\Console;

use App\Notification\Entity\NotificationChannel;
use App\Notification\Enum\ChannelType;
use App\Tests\Monitoring\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Uid\Uuid;

/**
 * @internal
 *
 * @coversNothing
 */
final class NotificationTestCommandTest extends DatabaseTestCase
{
    private const string WEBHOOK = 'https://discord.com/api/webhooks/123456/abc-DEF_789';

    public function test_picked_channel_gets_a_test_email(): void
    {
        $this->persistChannel('A-dev', ChannelType::EMAIL, ['address' => 'dev@shop.com']);
        $this->persistChannel('B-klient', ChannelType::EMAIL, ['address' => 'client@shop.com']);

        $tester = $this->sendTest(['1']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'To', 'client@shop.com');
        self::assertEmailTextBodyContains($email, 'kanał „B-klient” działa');
    }

    public function test_channels_that_look_the_same_are_told_apart(): void
    {
        $first = $this->persistChannel('ops', ChannelType::EMAIL, ['address' => 'first@shop.com']);
        $second = $this->persistChannel('ops', ChannelType::EMAIL, ['address' => 'second@shop.com']);

        $tester = $this->sendTest(['1']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'To', 'second@shop.com');
        $display = $this->display($tester);
        self::assertStringContainsString("ops (email) {$first->getId()}", $display);
        self::assertStringContainsString("ops (email) {$second->getId()}", $display);
    }

    public function test_picked_discord_channel_gets_a_test_message(): void
    {
        $this->persistChannel('Ops', ChannelType::DISCORD, ['webhookUrl' => self::WEBHOOK]);
        $urls = [];
        $this->mockHttp(new MockHttpClient(function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return new MockResponse('', ['http_code' => 204]);
        }));

        $tester = $this->sendTest(['0']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame([self::WEBHOOK], $urls);
    }

    public function test_disabled_channel_is_listed_and_still_gets_the_test(): void
    {
        $this->persistChannel('Stary', ChannelType::EMAIL, ['address' => 'old@shop.com'])->disable();
        $this->entityManager->flush();

        $tester = $this->sendTest(['0']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertEmailCount(1);
        $display = $this->display($tester);
        self::assertStringContainsString('Stary (email, disabled)', $display);
        self::assertStringContainsString('The channel is disabled', $display);
    }

    public function test_provider_error_is_reported(): void
    {
        $this->persistChannel('Ops', ChannelType::DISCORD, ['webhookUrl' => self::WEBHOOK]);
        $this->mockHttp(new MockHttpClient(new MockResponse('{}', ['http_code' => 500])));

        $tester = $this->sendTest(['0']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Status Code: 500', $this->display($tester));
    }

    public function test_invalid_saved_config_is_reported(): void
    {
        $this->persistChannel('Zepsuty', ChannelType::EMAIL, ['address' => 'nope']);

        $tester = $this->sendTest(['0']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('address:', $this->display($tester));
        self::assertEmailCount(0);
    }

    public function test_no_saved_channels_is_reported(): void
    {
        $tester = $this->sendTest(['0']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('no saved notification channels', $this->display($tester));
    }

    public function test_non_interactive_run_is_refused(): void
    {
        $this->persistChannel('Klient', ChannelType::EMAIL, ['address' => 'client@shop.com']);

        $tester = $this->sendTest([]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('interactive terminal', $this->display($tester));
        self::assertEmailCount(0);
    }

    /** @param list<string> $inputs answers to the channel question; none runs it non-interactively */
    private function sendTest(array $inputs): CommandTester
    {
        $tester = new CommandTester(new Application(self::$kernel)->find('app:notification:test'));
        $tester->setInputs($inputs);
        $tester->execute([], ['interactive' => $inputs !== []]);

        return $tester;
    }

    /** SymfonyStyle wraps long lines. */
    private function display(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }

    /** @param array<string, mixed> $config */
    private function persistChannel(string $name, ChannelType $type, array $config): NotificationChannel
    {
        $channel = new NotificationChannel(Uuid::v7(), $name, $type, $config);
        $this->entityManager->persist($channel);
        $this->entityManager->flush();

        return $channel;
    }
}
