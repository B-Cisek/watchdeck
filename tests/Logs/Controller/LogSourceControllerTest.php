<?php

declare(strict_types=1);

namespace App\Tests\Logs\Controller;

use App\Catalog\Entity\Service;
use App\Logs\Entity\LogLine;
use App\Logs\Entity\LogSource;
use App\Logs\LogTopic;
use App\Logs\Repository\LogLineRepository;
use App\Logs\Security\IngestToken;
use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Yaml\Yaml;

/**
 * @internal
 *
 * @coversNothing
 */
final class LogSourceControllerTest extends ApiTestCase
{
    public function test_requires_authentication(): void
    {
        $this->client->jsonRequest('POST', '/api/services/01935e5c-0000-7000-8000-000000000000/log-sources', ['containerName' => 'shop']);

        self::assertResponseStatusCodeSame(401);
    }

    public function test_adds_log_source_to_service(): void
    {
        $this->logIn();
        $service = new Service(Uuid::v7(), 'shop');
        $this->persist($service);
        $serviceId = $service->getId()->toRfc4122();

        $this->client->jsonRequest('POST', "/api/services/{$serviceId}/log-sources", ['containerName' => 'shop-app', 'host' => 'vps-1']);

        self::assertResponseStatusCodeSame(201);
        $payload = $this->json();
        $sourceId = $payload['logSource']['id'];
        self::assertSame([
            'id' => $sourceId,
            'serviceId' => $serviceId,
            'containerName' => 'shop-app',
            'host' => 'vps-1',
            'lastLogAt' => null,
        ], $payload['logSource']);

        $this->entityManager->clear();
        $source = $this->entityManager->find(LogSource::class, Uuid::fromString($sourceId));
        self::assertSame($serviceId, $source?->getService()->getId()->toRfc4122());
        self::assertSame('shop-app', $source->getContainerName());
    }

    public function test_returns_vector_config_for_the_container(): void
    {
        $this->logIn();
        $service = new Service(Uuid::v7(), 'shop');
        $this->persist($service);

        $this->client->jsonRequest('POST', "/api/services/{$service->getId()->toRfc4122()}/log-sources", ['containerName' => 'shop']);

        self::assertResponseStatusCodeSame(201);
        $payload = $this->json();
        $sourceId = $payload['logSource']['id'];
        $key = 'watchdeck_'.str_replace('-', '_', $sourceId);
        self::assertSame("watchdeck-{$sourceId}.yaml", $payload['vectorConfig']['fileName']);

        $config = Yaml::parse($payload['vectorConfig']['content']);
        self::assertSame(['shop'], $config['sources']["{$key}_docker"]['include_containers']);
        // Without it "shop" would also take the logs of "shop-db".
        self::assertSame('.container_name == "shop"', $config['transforms']["{$key}_exact"]['condition']);
        self::assertSame(["{$key}_exact"], $config['sinks'][$key]['inputs']);
        self::assertSame('http://localhost/api/ingest/logs', $config['sinks'][$key]['uri']);
        self::assertSame('bearer', $config['sinks'][$key]['auth']['strategy']);
        self::assertSame('newline_delimited', $config['sinks'][$key]['framing']['method']);
    }

    public function test_token_in_the_vector_config_lets_vector_send_logs(): void
    {
        $this->logIn();
        $service = new Service(Uuid::v7(), 'shop');
        $this->persist($service);
        $this->client->jsonRequest('POST', "/api/services/{$service->getId()->toRfc4122()}/log-sources", ['containerName' => 'shop']);
        $sink = array_values(Yaml::parse($this->json()['vectorConfig']['content'])['sinks'])[0];

        $this->client->request('POST', $sink['uri'], server: [
            'CONTENT_TYPE' => 'application/x-ndjson',
            'HTTP_AUTHORIZATION' => 'Bearer '.$sink['auth']['token'],
        ], content: json_encode([
            'container_id' => 'abc',
            'container_name' => 'shop',
            'message' => 'hello',
            'stream' => 'stdout',
            'timestamp' => '2026-11-26T10:00:00Z',
        ], \JSON_THROW_ON_ERROR));

        self::assertResponseIsSuccessful();
        self::assertSame(['received' => 1, 'stored' => 1], $this->json());
    }

    public function test_stores_only_the_hash_of_the_token(): void
    {
        $this->logIn();
        $service = new Service(Uuid::v7(), 'shop');
        $this->persist($service);
        $this->client->jsonRequest('POST', "/api/services/{$service->getId()->toRfc4122()}/log-sources", ['containerName' => 'shop']);
        $token = array_values(Yaml::parse($this->json()['vectorConfig']['content'])['sinks'])[0]['auth']['token'];

        $stored = $this->entityManager->getConnection()->fetchOne('SELECT ingest_token_hash FROM log_sources');

        self::assertSame(new IngestToken($token)->hash(), $stored);
        self::assertNotSame($token, $stored);
    }

    public function test_blank_host_is_stored_as_null(): void
    {
        $this->logIn();
        $service = new Service(Uuid::v7(), 'shop');
        $this->persist($service);

        $this->client->jsonRequest('POST', "/api/services/{$service->getId()->toRfc4122()}/log-sources", ['containerName' => 'shop', 'host' => '  ']);

        self::assertResponseStatusCodeSame(201);
        self::assertNull($this->json()['logSource']['host']);
    }

    #[TestWith([''])]
    #[TestWith(['-shop'])]
    #[TestWith(['shop app'])]
    #[TestWith(['shop"; .x == "'])]
    public function test_rejects_invalid_container_name(string $containerName): void
    {
        $this->logIn();
        $service = new Service(Uuid::v7(), 'shop');
        $this->persist($service);

        $this->client->jsonRequest('POST', "/api/services/{$service->getId()->toRfc4122()}/log-sources", ['containerName' => $containerName]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['containerName'], array_keys($this->json()['errors']));
        self::assertSame(0, $this->entityManager->getRepository(LogSource::class)->count());
    }

    public function test_unknown_service_is_not_found(): void
    {
        $this->logIn();

        $this->client->jsonRequest('POST', '/api/services/01935e5c-0000-7000-8000-000000000000/log-sources', ['containerName' => 'shop']);

        self::assertResponseStatusCodeSame(404);
    }

    #[TestWith(['/api/services/01935e5c-0000-7000-8000-000000000000/log-sources'])]
    #[TestWith(['/api/log-sources/01935e5c-0000-7000-8000-000000000000/logs'])]
    public function test_reading_requires_authentication(string $path): void
    {
        $this->client->request('GET', $path);

        self::assertResponseStatusCodeSame(401);
    }

    public function test_lists_log_sources_of_the_service_in_the_order_they_were_added(): void
    {
        $this->logIn();
        $shop = new Service(Uuid::v7(), 'shop');
        $blog = new Service(Uuid::v7(), 'blog');
        $app = new LogSource(Uuid::v7(), $shop, 'shop-app', self::tokenHash(), 'vps-1');
        $worker = new LogSource(Uuid::v7(), $shop, 'shop-worker', self::tokenHash());
        $this->persist($shop, $blog, $app, $worker, new LogSource(Uuid::v7(), $blog, 'blog', self::tokenHash()));

        $this->client->request('GET', "/api/services/{$shop->getId()->toRfc4122()}/log-sources");

        self::assertResponseIsSuccessful();
        self::assertSame([
            [
                'id' => $app->getId()->toRfc4122(),
                'serviceId' => $shop->getId()->toRfc4122(),
                'containerName' => 'shop-app',
                'host' => 'vps-1',
                'lastLogAt' => null,
            ],
            [
                'id' => $worker->getId()->toRfc4122(),
                'serviceId' => $shop->getId()->toRfc4122(),
                'containerName' => 'shop-worker',
                'host' => null,
                'lastLogAt' => null,
            ],
        ], $this->json());
    }

    public function test_returns_newest_lines_of_the_container_only_oldest_first(): void
    {
        $this->logIn();
        $shop = new Service(Uuid::v7(), 'shop');
        $app = new LogSource(Uuid::v7(), $shop, 'shop-app', self::tokenHash());
        $worker = new LogSource(Uuid::v7(), $shop, 'shop-worker', self::tokenHash());
        $this->persist($shop, $app, $worker);
        $this->insertLines(
            [$app, '10:00:01', 'stdout', 'oldest, cut by the limit'],
            [$app, '10:00:03', 'stderr', 'third'],
            [$app, '10:00:02', 'stdout', 'second'],
            // Newer and noisier, yet it takes no room from shop-app.
            [$worker, '10:00:04', 'stdout', 'worker'],
            [$worker, '10:00:06', 'stdout', 'worker again'],
            [$app, '10:00:05', 'stdout', 'newest'],
        );

        $this->client->request('GET', "/api/log-sources/{$app->getId()->toRfc4122()}/logs?limit=3");

        self::assertResponseIsSuccessful();
        $lines = $this->json();
        self::assertSame(
            [['shop-app', 'stdout', 'second'], ['shop-app', 'stderr', 'third'], ['shop-app', 'stdout', 'newest']],
            array_map(static fn (array $l) => [$l['container'], $l['stream'], $l['message']], $lines),
        );
        self::assertSame(['id', 'sourceId', 'container', 'loggedAt', 'stream', 'message'], array_keys($lines[0]));
        self::assertSame($app->getId()->toRfc4122(), $lines[0]['sourceId']);
        self::assertIsInt($lines[0]['id']);
        self::assertSame('2026-11-26T10:00:02+00:00', $lines[0]['loggedAt']);
    }

    public function test_before_pages_back_to_older_lines(): void
    {
        $this->logIn();
        [$source] = $this->sourceOfShop();
        $this->insertLines(
            [$source, '10:00:01', 'stdout', 'one'],
            [$source, '10:00:02', 'stdout', 'two'],
            [$source, '10:00:03', 'stdout', 'three'],
            [$source, '10:00:04', 'stdout', 'four'],
        );
        $this->client->request('GET', "/api/log-sources/{$source->getId()->toRfc4122()}/logs?limit=2");
        $oldest = $this->json()[0];
        self::assertSame('three', $oldest['message']);

        $this->client->request('GET', "/api/log-sources/{$source->getId()->toRfc4122()}/logs?limit=2&before={$oldest['id']}");

        self::assertResponseIsSuccessful();
        self::assertSame(['one', 'two'], array_column($this->json(), 'message'));
    }

    public function test_before_keeps_lines_of_the_same_second(): void
    {
        $this->logIn();
        [$source] = $this->sourceOfShop();
        // Inserted out of order, as Vector's batches may come: ids and times disagree.
        $this->insertLines(
            [$source, '10:00:00.300000', 'stdout', 'c'],
            [$source, '10:00:00.100000', 'stdout', 'a'],
            [$source, '10:00:00.200000', 'stdout', 'b'],
        );
        $this->client->request('GET', "/api/log-sources/{$source->getId()->toRfc4122()}/logs?limit=1");
        $newest = $this->json()[0];
        self::assertSame('c', $newest['message']);

        $this->client->request('GET', "/api/log-sources/{$source->getId()->toRfc4122()}/logs?before={$newest['id']}");

        self::assertSame(['a', 'b'], array_column($this->json(), 'message'));
    }

    public function test_before_a_line_of_another_source_returns_nothing(): void
    {
        $this->logIn();
        [$source, $service] = $this->sourceOfShop();
        $other = new LogSource(Uuid::v7(), $service, 'shop-db', self::tokenHash());
        $this->persist($other);
        $this->insertLines([$source, '10:00:01', 'stdout', 'mine'], [$other, '10:00:02', 'stdout', 'not mine']);
        $this->client->request('GET', "/api/log-sources/{$other->getId()->toRfc4122()}/logs");
        $otherId = $this->json()[0]['id'];

        $this->client->request('GET', "/api/log-sources/{$source->getId()->toRfc4122()}/logs?before={$otherId}");

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->json());
    }

    public function test_grants_the_mercure_topic_of_the_container_and_names_the_hub(): void
    {
        $this->logIn();
        [$source] = $this->sourceOfShop();

        $this->client->request('GET', "/api/log-sources/{$source->getId()->toRfc4122()}/logs");

        self::assertResponseIsSuccessful();
        $cookie = $this->client->getResponse()->headers->getCookies()[0] ?? null;
        self::assertSame(self::getContainer()->get(HubInterface::class)->getCookieName(), $cookie?->getName());
        self::assertTrue($cookie->isHttpOnly());
        $claims = json_decode(base64_decode(strtr(explode('.', (string) $cookie->getValue())[1], '-_', '+/'), true), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(
            [['type' => 'https://mercure.rocks/authorization-detail', 'actions' => ['subscribe'], 'topics' => [['match' => LogTopic::of($source)]]]],
            $claims['authorization_details'],
        );
        self::assertStringContainsString('<http://localhost/.well-known/mercure>; rel="mercure"', (string) $this->client->getResponse()->headers->get('Link'));
    }

    #[TestWith(['limit=0'])]
    #[TestWith(['limit=1001'])]
    #[TestWith(['limit=many'])]
    #[TestWith(['before=0'])]
    #[TestWith(['before=last'])]
    public function test_rejects_invalid_query(string $query): void
    {
        $this->logIn();
        [$source] = $this->sourceOfShop();

        $this->client->request('GET', "/api/log-sources/{$source->getId()->toRfc4122()}/logs?{$query}");

        self::assertResponseStatusCodeSame(422);
    }

    public function test_logs_of_unknown_source_are_not_found(): void
    {
        $this->logIn();

        $this->client->request('GET', '/api/log-sources/01935e5c-0000-7000-8000-000000000000/logs');

        self::assertResponseStatusCodeSame(404);
    }

    /** @return array{LogSource, Service} */
    private function sourceOfShop(): array
    {
        $service = new Service(Uuid::v7(), 'shop');
        $source = new LogSource(Uuid::v7(), $service, 'shop', self::tokenHash());
        $this->persist($service, $source);

        return [$source, $service];
    }

    private static function tokenHash(): string
    {
        return IngestToken::generate()->hash();
    }

    /** @param array{LogSource, string, string, string} ...$lines source, time on 2026-11-26, stream, message */
    private function insertLines(array ...$lines): void
    {
        /** @var LogLineRepository $repository */
        $repository = $this->entityManager->getRepository(LogLine::class);
        $repository->insertIgnoringDuplicates(array_map(static fn (array $l) => [
            'log_source_id' => $l[0]->getId()->toRfc4122(),
            'docker_id' => 'abc',
            'logged_at' => "2026-11-26 {$l[1]}",
            'stream' => $l[2],
            'message' => $l[3],
            'event_hash' => hash('sha256', $l[1].$l[3]),
        ], $lines));
    }
}
