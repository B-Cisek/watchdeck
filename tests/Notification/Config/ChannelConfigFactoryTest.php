<?php

declare(strict_types=1);

namespace App\Tests\Notification\Config;

use App\Notification\Config\ChannelConfigFactory;
use App\Notification\Config\DiscordChannelConfig;
use App\Notification\Config\EmailChannelConfig;
use App\Notification\Enum\ChannelType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\MissingConstructorArgumentsException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * @internal
 *
 * @coversNothing
 */
final class ChannelConfigFactoryTest extends KernelTestCase
{
    private ChannelConfigFactory $factory;

    protected function setUp(): void
    {
        $this->factory = self::getContainer()->get(ChannelConfigFactory::class);
    }

    public function test_email_config(): void
    {
        $config = $this->factory->create(ChannelType::EMAIL, ['address' => 'client@shop.com']);

        self::assertEquals(new EmailChannelConfig('client@shop.com'), $config);
    }

    public function test_discord_config(): void
    {
        $url = 'https://discord.com/api/webhooks/123456/abc-DEF_789';

        $config = $this->factory->create(ChannelType::DISCORD, ['webhookUrl' => $url]);

        self::assertEquals(new DiscordChannelConfig($url), $config);
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_rejected(ChannelType $type, array $data): void
    {
        $this->expectException(ValidationFailedException::class);

        $this->factory->create($type, $data);
    }

    /** @return iterable<string, array{ChannelType, array<string, mixed>}> */
    public static function invalidValues(): iterable
    {
        yield 'not an email' => [ChannelType::EMAIL, ['address' => 'client']];

        yield 'blank email' => [ChannelType::EMAIL, ['address' => '']];

        yield 'not a discord webhook' => [ChannelType::DISCORD, ['webhookUrl' => 'https://example.com/hook']];
    }

    public function test_missing_field_is_rejected(): void
    {
        $this->expectException(MissingConstructorArgumentsException::class);

        $this->factory->create(ChannelType::EMAIL, []);
    }

    public function test_field_of_another_type_is_rejected(): void
    {
        $this->expectException(ExtraAttributesException::class);

        $this->factory->create(ChannelType::EMAIL, ['address' => 'client@shop.com', 'webhookUrl' => 'x']);
    }
}
