<?php

declare(strict_types=1);

namespace App\Tests\Alerting\Controller;

use App\Alerting\Entity\AlertRule;
use App\Alerting\Enum\TriggerType;
use App\Catalog\Entity\Service;
use App\Logs\Entity\LogSource;
use App\Monitoring\Entity\Check;
use App\Notification\Entity\NotificationChannel;
use App\Tests\Alerting\AlertRuleFactory;
use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Uid\Uuid;

/**
 * @internal
 *
 * @coversNothing
 */
final class AlertRuleControllerTest extends ApiTestCase
{
    private const string UNKNOWN_ID = '01935e5c-0000-7000-8000-000000000000';

    private Service $service;
    private Check $check;
    private LogSource $logSource;
    private NotificationChannel $email;
    private NotificationChannel $discord;

    /** Of another service. */
    private Check $otherCheck;
    private LogSource $otherLogSource;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = AlertRuleFactory::service('shop');
        $this->check = AlertRuleFactory::check($this->service);
        $this->logSource = AlertRuleFactory::logSource($this->service, 'shop-app');
        $this->email = AlertRuleFactory::channel('email');
        $this->discord = AlertRuleFactory::channel('discord');

        $other = AlertRuleFactory::service('blog');
        $this->otherCheck = AlertRuleFactory::check($other);
        $this->otherLogSource = AlertRuleFactory::logSource($other, 'blog-app');

        $this->persist(
            $this->service,
            $this->check,
            $this->logSource,
            $this->email,
            $this->discord,
            $other,
            $this->otherCheck,
            $this->otherLogSource,
        );
    }

    #[TestWith(['GET', '/api/alert-rules'])]
    #[TestWith(['POST', '/api/services/'.self::UNKNOWN_ID.'/alert-rules'])]
    #[TestWith(['PUT', '/api/alert-rules/'.self::UNKNOWN_ID])]
    #[TestWith(['DELETE', '/api/alert-rules/'.self::UNKNOWN_ID])]
    public function test_requires_authentication(string $method, string $url): void
    {
        $this->client->jsonRequest($method, $url, ['trigger' => 'check_failed', 'channelIds' => []]);

        self::assertResponseStatusCodeSame(401);
    }

    public function test_creates_check_failed_rule(): void
    {
        $this->logIn();

        $this->create([
            'trigger' => 'check_failed',
            'config' => ['failures' => 3],
            'checkId' => $this->id($this->check),
            'channelIds' => [$this->id($this->email), $this->id($this->discord)],
        ]);

        self::assertResponseStatusCodeSame(201);
        $payload = $this->json();
        self::assertEqualsCanonicalizing([$this->id($this->email), $this->id($this->discord)], $payload['channelIds']);
        unset($payload['channelIds']);
        self::assertSame([
            'id' => $payload['id'],
            'serviceId' => $this->id($this->service),
            'scope' => 'check',
            'trigger' => 'check_failed',
            'config' => ['failures' => 3],
            'checkId' => $this->id($this->check),
            'logSourceId' => null,
            'cooldownSeconds' => 0,
            'enabled' => true,
            'lastFiredAt' => null,
        ], $payload);

        $rule = $this->find($payload['id']);
        self::assertSame(TriggerType::CHECK_FAILED, $rule->getTrigger());
        self::assertTrue($this->check->getId()->equals($rule->getCheck()?->getId()));
        self::assertCount(2, $rule->getChannels());
    }

    public function test_left_out_config_takes_the_defaults(): void
    {
        $this->logIn();

        $this->create(['trigger' => 'check_failed', 'checkId' => $this->id($this->check), 'channelIds' => [$this->id($this->email)]]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['failures' => 3], $this->json()['config']);
    }

    public function test_creates_log_rule_for_one_container(): void
    {
        $this->logIn();

        $this->create([
            'trigger' => 'log_regex',
            'config' => ['pattern' => '/error \d+/i', 'occurrences' => 5, 'windowSeconds' => 600],
            'logSourceId' => $this->id($this->logSource),
            'channelIds' => [$this->id($this->discord)],
            'cooldownSeconds' => 300,
            'enabled' => false,
        ]);

        self::assertResponseStatusCodeSame(201);
        $payload = $this->json();
        self::assertSame('container', $payload['scope']);
        self::assertSame(['pattern' => '/error \d+/i', 'occurrences' => 5, 'windowSeconds' => 600], $payload['config']);
        self::assertSame($this->id($this->logSource), $payload['logSourceId']);
        self::assertNull($payload['checkId']);
        self::assertSame(300, $payload['cooldownSeconds']);
        self::assertFalse($payload['enabled']);
    }

    public function test_creates_log_rule_for_every_container_of_the_service(): void
    {
        $this->logIn();

        $this->create(['trigger' => 'log_contains', 'config' => ['text' => 'OOM'], 'channelIds' => [$this->id($this->email)]]);

        self::assertResponseStatusCodeSame(201);
        $payload = $this->json();
        self::assertSame('container', $payload['scope']);
        self::assertNull($payload['logSourceId']);
        self::assertSame(['text' => 'OOM', 'caseSensitive' => false, 'occurrences' => 1, 'windowSeconds' => null], $payload['config']);
    }

    public function test_a_channel_given_twice_is_kept_once(): void
    {
        $this->logIn();

        $this->create([
            'trigger' => 'check_failed',
            'checkId' => $this->id($this->check),
            'channelIds' => [$this->id($this->email), $this->id($this->email)],
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([$this->id($this->email)], $this->json()['channelIds']);
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('invalidRules')]
    public function test_rejects_invalid_rule(array $body, string $propertyPath): void
    {
        $this->logIn();

        $this->create($this->resolve($body));

        self::assertResponseStatusCodeSame(422);
        $errors = $this->json()['errors'];
        self::assertSame([$propertyPath], array_keys($errors));
        self::assertNotSame('', $errors[$propertyPath][0]);
        self::assertSame(0, $this->entityManager->getRepository(AlertRule::class)->count());
    }

    /**
     * Ids are given by name and resolved in the test: the entities only exist once it runs.
     *
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidRules(): iterable
    {
        $check = ['trigger' => 'check_failed', 'checkId' => 'check', 'channelIds' => ['email']];
        $log = ['trigger' => 'log_contains', 'config' => ['text' => 'ERROR'], 'channelIds' => ['email']];

        yield 'unknown trigger' => [[...$check, 'trigger' => 'cpu_high'], 'trigger'];

        yield 'check rule without a check' => [[...$check, 'checkId' => null], 'checkId'];

        yield 'check rule with a log source' => [[...$check, 'logSourceId' => 'logSource'], 'logSourceId'];

        yield 'unknown check' => [[...$check, 'checkId' => self::UNKNOWN_ID], 'checkId'];

        yield 'check of another service' => [[...$check, 'checkId' => 'otherCheck'], 'checkId'];

        yield 'log rule with a check' => [[...$log, 'checkId' => 'check'], 'checkId'];

        yield 'unknown log source' => [[...$log, 'logSourceId' => self::UNKNOWN_ID], 'logSourceId'];

        yield 'log source of another service' => [[...$log, 'logSourceId' => 'otherLogSource'], 'logSourceId'];

        yield 'no channels' => [[...$check, 'channelIds' => []], 'channelIds'];

        yield 'unknown channel' => [[...$check, 'channelIds' => ['email', self::UNKNOWN_ID]], 'channelIds[1]'];

        yield 'channel id not a uuid' => [[...$check, 'channelIds' => ['nope']], 'channelIds[0]'];

        yield 'invalid config value' => [[...$check, 'config' => ['failures' => 0]], 'config.failures'];

        yield 'unknown config field' => [[...$check, 'config' => ['failures' => 3, 'every' => 2]], 'config.every'];

        yield 'config of another trigger' => [[...$log, 'config' => ['failures' => 3]], 'config.text'];

        yield 'invalid regex' => [[...$log, 'trigger' => 'log_regex', 'config' => ['pattern' => '/(error/']], 'config.pattern'];

        yield 'occurrences without a window' => [[...$log, 'config' => ['text' => 'ERROR', 'occurrences' => 5]], 'config.windowSeconds'];

        yield 'negative cooldown' => [[...$check, 'cooldownSeconds' => -1], 'cooldownSeconds'];
    }

    public function test_create_on_unknown_service_is_not_found(): void
    {
        $this->logIn();

        $this->client->jsonRequest('POST', '/api/services/'.self::UNKNOWN_ID.'/alert-rules', [
            'trigger' => 'log_contains',
            'config' => ['text' => 'ERROR'],
            'channelIds' => [$this->id($this->email)],
        ]);

        self::assertResponseStatusCodeSame(404);
    }

    public function test_lists_rules_of_a_check_or_a_service(): void
    {
        $this->logIn();
        $checkRule = AlertRuleFactory::checkFailed($this->check, [$this->email]);
        $logRule = AlertRuleFactory::logContains(logSource: $this->logSource);
        $otherRule = AlertRuleFactory::checkFailed($this->otherCheck, [$this->email]);
        $this->persist(...$logRule->getChannels());
        $this->persist($checkRule, $logRule, $otherRule);

        $this->client->request('GET', '/api/alert-rules?checkId='.$this->id($this->check));
        self::assertResponseIsSuccessful();
        self::assertSame([$this->id($checkRule)], array_column($this->json(), 'id'));

        $this->client->request('GET', '/api/alert-rules?serviceId='.$this->id($this->service));
        self::assertSame([$this->id($checkRule), $this->id($logRule)], array_column($this->json(), 'id'));

        $this->client->request('GET', '/api/alert-rules');
        self::assertSame([$this->id($checkRule), $this->id($logRule), $this->id($otherRule)], array_column($this->json(), 'id'));
    }

    public function test_list_rejects_an_invalid_filter(): void
    {
        $this->logIn();

        $this->client->request('GET', '/api/alert-rules?checkId=nope');

        self::assertResponseStatusCodeSame(422);
    }

    public function test_updates_rule_and_starts_its_counting_over(): void
    {
        $this->logIn();
        $rule = AlertRuleFactory::logContains(logSource: $this->logSource, config: ['text' => 'ERROR'], cooldownSeconds: 300);
        $rule->fired(new \DateTimeImmutable('2026-12-03 12:00:00'));
        $this->persist(...$rule->getChannels());
        $this->persist($rule);

        $this->client->jsonRequest('PUT', '/api/alert-rules/'.$this->id($rule), [
            'trigger' => 'log_regex',
            'config' => ['pattern' => '/fatal/i'],
            'channelIds' => [$this->id($this->discord)],
            'cooldownSeconds' => 60,
            'enabled' => false,
        ]);

        self::assertResponseIsSuccessful();
        $payload = $this->json();
        self::assertSame('log_regex', $payload['trigger']);
        self::assertSame($this->id($this->service), $payload['serviceId']);
        self::assertNull($payload['logSourceId']);
        self::assertSame([$this->id($this->discord)], $payload['channelIds']);
        self::assertNull($payload['lastFiredAt']);

        $stored = $this->find($payload['id']);
        self::assertSame(['pattern' => '/fatal/i', 'occurrences' => 1, 'windowSeconds' => null], $stored->getConfig());
        self::assertSame(60, $stored->getCooldownSeconds());
        self::assertFalse($stored->isEnabled());
    }

    public function test_update_checks_the_subject_against_the_rules_service(): void
    {
        $this->logIn();
        $rule = AlertRuleFactory::checkFailed($this->check, [$this->email]);
        $this->persist($rule);

        $this->client->jsonRequest('PUT', '/api/alert-rules/'.$this->id($rule), [
            'trigger' => 'check_failed',
            'checkId' => $this->id($this->otherCheck),
            'channelIds' => [$this->id($this->email)],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['checkId'], array_keys($this->json()['errors']));
    }

    public function test_update_of_unknown_rule_is_not_found(): void
    {
        $this->logIn();

        $this->client->jsonRequest('PUT', '/api/alert-rules/'.self::UNKNOWN_ID, [
            'trigger' => 'check_failed',
            'checkId' => $this->id($this->check),
            'channelIds' => [$this->id($this->email)],
        ]);

        self::assertResponseStatusCodeSame(404);
    }

    public function test_deletes_rule(): void
    {
        $this->logIn();
        $rule = AlertRuleFactory::checkFailed($this->check, [$this->email]);
        $this->persist($rule);

        $this->client->request('DELETE', '/api/alert-rules/'.$this->id($rule));

        self::assertResponseStatusCodeSame(204);
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(AlertRule::class, $rule->getId()));
        self::assertNotNull($this->entityManager->find(NotificationChannel::class, $this->email->getId()));
    }

    public function test_delete_of_unknown_rule_is_not_found(): void
    {
        $this->logIn();

        $this->client->request('DELETE', '/api/alert-rules/'.self::UNKNOWN_ID);

        self::assertResponseStatusCodeSame(404);
    }

    /** @param array<string, mixed> $body */
    private function create(array $body): void
    {
        $this->client->jsonRequest('POST', '/api/services/'.$this->id($this->service).'/alert-rules', $body);
    }

    private function find(string $id): AlertRule
    {
        $this->entityManager->clear();

        return $this->entityManager->find(AlertRule::class, Uuid::fromString($id)) ?? self::fail('Rule not stored.');
    }

    private function id(AlertRule|Check|LogSource|NotificationChannel|Service $entity): string
    {
        return $entity->getId()->toRfc4122();
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function resolve(array $body): array
    {
        $byName = fn (mixed $value): mixed => match ($value) {
            'check' => $this->id($this->check),
            'otherCheck' => $this->id($this->otherCheck),
            'logSource' => $this->id($this->logSource),
            'otherLogSource' => $this->id($this->otherLogSource),
            'email' => $this->id($this->email),
            default => $value,
        };

        foreach (['checkId', 'logSourceId'] as $field) {
            if (isset($body[$field])) {
                $body[$field] = $byName($body[$field]);
            }
        }
        $body['channelIds'] = array_map($byName, $body['channelIds']);

        return $body;
    }
}
