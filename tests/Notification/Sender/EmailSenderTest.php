<?php

declare(strict_types=1);

namespace App\Tests\Notification\Sender;

use App\Notification\Config\EmailChannelConfig;
use App\Notification\Message\NotificationMessage;
use App\Notification\Sender\EmailSender;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Email;
use Symfony\Component\Notifier\NotifierInterface;

/**
 * @internal
 *
 * @coversNothing
 */
final class EmailSenderTest extends KernelTestCase
{
    public function test_email_channel_sends_the_message_to_its_address(): void
    {
        $sender = new EmailSender(self::getContainer()->get(NotifierInterface::class));

        $sender->send(
            new EmailChannelConfig('client@shop.com'),
            new NotificationMessage('Shop / Homepage nie działa', 'Od 2026-12-02 10:15:00'),
        );

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', 'client@shop.com');
        self::assertEmailAddressContains($email, 'From', 'notifications@watchdeck.com');
        self::assertStringContainsString('Shop / Homepage nie działa', (string) $email->getSubject());
        self::assertEmailTextBodyContains($email, 'Od 2026-12-02 10:15:00');
    }
}
