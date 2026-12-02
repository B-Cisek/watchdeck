<?php

declare(strict_types=1);

namespace App\Notification\Console;

use App\Notification\Config\ChannelConfigFactory;
use App\Notification\Entity\NotificationChannel;
use App\Notification\Message\NotificationMessage;
use App\Notification\Repository\NotificationChannelRepository;
use App\Notification\Sender\NotificationDispatcher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

#[AsCommand(
    name: 'app:notification:test',
    description: 'Pick a saved notification channel and send a test notification to it',
)]
final readonly class NotificationTestCommand
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private ChannelConfigFactory $configFactory,
        private NotificationDispatcher $dispatcher,
    ) {}

    public function __invoke(InputInterface $input, SymfonyStyle $io): int
    {
        $channel = $this->choose($input, $io);

        if ($channel === null) {
            return Command::FAILURE;
        }

        if (!$channel->isEnabled()) {
            $io->note('The channel is disabled: real notifications skip it, but the test is sent anyway.');
        }

        try {
            $config = $this->configFactory->create($channel->getType(), $channel->getConfig());
        } catch (ValidationFailedException $e) {
            foreach ($e->getViolations() as $violation) {
                $io->error(\sprintf('%s: %s', $violation->getPropertyPath(), $violation->getMessage()));
            }

            return Command::FAILURE;
        } catch (SerializerException $e) {
            $io->error(\sprintf('Invalid config: %s', $e->getMessage()));

            return Command::FAILURE;
        }

        try {
            $this->dispatcher->dispatch($channel->getType(), $config, $this->message($channel->getName()));
        } catch (\Throwable $e) {
            // Mail goes through the sync Messenger bus, which wraps the transport error.
            $cause = $e instanceof HandlerFailedException ? ($e->getPrevious() ?? $e) : $e;
            $io->error(\sprintf('Sending to the channel "%s" failed: %s', $channel->getName(), $cause->getMessage()));

            return Command::FAILURE;
        }

        $io->success(\sprintf('Test notification sent to the channel "%s".', $channel->getName()));

        return Command::SUCCESS;
    }

    private function choose(InputInterface $input, SymfonyStyle $io): ?NotificationChannel
    {
        $channels = $this->channels->findBy([], ['name' => 'ASC', 'id' => 'ASC']);

        if ($channels === []) {
            $io->error('There are no saved notification channels.');

            return null;
        }

        if (!$input->isInteractive()) {
            $io->error('This command asks which channel to test: run it in an interactive terminal.');

            return null;
        }

        $labels = array_map(
            static fn (NotificationChannel $c): string => \sprintf('%s (%s%s)', $c->getName(), $c->getType()->value, $c->isEnabled() ? '' : ', disabled'),
            $channels,
        );
        // The choice answers with the label, so channels that look the same are told apart by their id.
        $counts = array_count_values($labels);
        foreach ($labels as $i => $label) {
            if ($counts[$label] > 1) {
                $labels[$i] = \sprintf('%s %s', $label, $channels[$i]->getId());
            }
        }
        $picked = array_search($io->choice('Channel', $labels), $labels, true);

        return $channels[$picked];
    }

    private function message(string $channelName): NotificationMessage
    {
        return new NotificationMessage(
            'Watchdeck: test powiadomienia',
            \sprintf('Jeśli to widzisz, kanał „%s” działa. Wysłano %s.', $channelName, new \DateTimeImmutable()->format('Y-m-d H:i:s')),
        );
    }
}
