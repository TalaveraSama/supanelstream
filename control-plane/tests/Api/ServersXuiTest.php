<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * XUI One model: main server auto-created, lb registration + install check,
 * heartbeat stats, stream-to-server assignment and the engine rollup.
 */
final class ServersXuiTest extends WebTestCase
{
    /**
     * @return array{0: \Symfony\Bundle\FrameworkBundle\KernelBrowser, 1: EntityManagerInterface}
     */
    private function seed(): array
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $tool->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $tool->createSchema($em->getMetadataFactory()->getAllMetadata());

        $tenant = new Tenant('Demo', 'demo');
        $user = new User($tenant, 'owner@example.com', password_hash('correct-horse-battery', PASSWORD_ARGON2ID), ['ROLE_OWNER']);
        $em->persist($tenant);
        $em->persist($user);
        $em->flush();

        return [$client, $em];
    }

    /**
     * @return array<string, string>
     */
    private function login(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client): array
    {
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        self::assertResponseIsSuccessful();
        $login = json_decode((string) $client->getResponse()->getContent(), true);

        return ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];
    }

    public function testMainAutoCreatedAndLbFlow(): void
    {
        [$client] = $this->seed();
        $headers = $this->login($client);

        // First visit creates the "main" server (the panel host) automatically.
        $client->request('GET', '/api/v1/servers', [], [], $headers);
        self::assertResponseIsSuccessful();
        $list = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $list['data']);
        self::assertSame('main', $list['data'][0]['role']);
        self::assertSame('installed', $list['data'][0]['install_status']);
        self::assertTrue($list['data'][0]['healthy']);
        $mainId = $list['data'][0]['id'];

        // Register a load balancer with XUI-style SSH fields.
        $client->jsonRequest('POST', '/api/v1/servers', [
            'name' => 'lb-1',
            'host' => '127.0.0.1',
            'port' => 54321,
            'role' => 'lb',
            'ssh_port' => 54322,
            'ssh_user' => 'root',
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $lb = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('lb', $lb['role']);
        self::assertSame(54322, $lb['ssh_port']);
        self::assertSame('root', $lb['ssh_user']);
        self::assertSame('pending', $lb['install_status']);
        self::assertSame(0, $lb['streams_assigned']);
        $token = $lb['heartbeat_token'];

        // Legacy role "edge" is rejected — the model is main|lb now.
        $client->jsonRequest('POST', '/api/v1/servers', [
            'name' => 'old-edge',
            'host' => '127.0.0.1',
            'role' => 'edge',
        ], $headers);
        self::assertResponseStatusCodeSame(422);

        // Install check probes ssh + streaming ports (both closed here → failed).
        $client->request('POST', '/api/v1/servers/' . $lb['id'] . '/install', [], [], $headers);
        self::assertResponseIsSuccessful();
        $checked = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('failed', $checked['install_status']);
        self::assertStringContainsString('unreachable', (string) $checked['install_detail']);

        // Heartbeat with stats (monitoring payload).
        $client->request(
            'POST',
            '/api/v1/servers/' . $lb['id'] . '/heartbeat',
            [],
            [],
            ['HTTP_X_SERVER_TOKEN' => $token, 'CONTENT_TYPE' => 'application/json'],
            json_encode(['stats' => ['cpu_percent' => 42.0, 'connections' => 12, 'junk' => 'x']])
        );
        self::assertResponseIsSuccessful();

        $client->request('GET', '/api/v1/servers/' . $lb['id'], [], [], $headers);
        self::assertResponseIsSuccessful();
        $after = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertNotNull($after['last_seen_at']);
        self::assertEqualsWithDelta(42.0, (float) $after['stats']['cpu_percent'], 0.001);
        self::assertSame(12, $after['stats']['connections']);
        self::assertArrayNotHasKey('junk', $after['stats']);
        self::assertNotNull($after['stats_at']);
        self::assertTrue($after['healthy']);

        // Main stays installed/routable; the pending lb is held back.
        $client->request('GET', '/api/v1/servers/' . $mainId, [], [], $headers);
        self::assertResponseIsSuccessful();

        // Stream assignment (XUI: edit stream → Streaming servers).
        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'Canal 1',
            'kind' => 'live',
            'source_url' => 'https://origin.example.com/live.m3u8',
            'server_ids' => [$lb['id']],
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $stream = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame([$lb['id']], $stream['server_ids']);

        // Unknown server id is rejected.
        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'Canal 2',
            'kind' => 'live',
            'source_url' => 'https://origin.example.com/live2.m3u8',
            'server_ids' => ['018f0000-0000-7000-8000-000000000001'],
        ], $headers);
        self::assertResponseStatusCodeSame(422);

        // Unassigned stream defaults to the main node in the engine view.
        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'Canal 2',
            'kind' => 'live',
            'source_url' => 'https://origin.example.com/live2.m3u8',
        ], $headers);
        self::assertResponseStatusCodeSame(201);

        // Engine overview: per-server rollup + per-stream server status.
        $client->request('GET', '/api/v1/engine/overview', [], [], $headers);
        self::assertResponseIsSuccessful();
        $overview = json_decode((string) $client->getResponse()->getContent(), true);
        $byName = [];
        foreach ($overview['servers'] as $row) {
            $byName[$row['name']] = $row;
        }
        self::assertArrayHasKey('main', $byName);
        self::assertArrayHasKey('lb-1', $byName);
        self::assertTrue($byName['main']['healthy']);
        self::assertSame('installed', $byName['main']['install_status']);
        self::assertEqualsWithDelta(42.0, (float) $byName['lb-1']['stats']['cpu_percent'], 0.001);
        self::assertSame(1, $byName['lb-1']['streams_assigned']);

        $rowsByName = [];
        foreach ($overview['data'] as $row) {
            $rowsByName[$row['name']] = $row;
        }
        self::assertSame('lb-1', $rowsByName['Canal 1']['servers'][0]['name']);
        self::assertSame('online', $rowsByName['Canal 1']['servers'][0]['status']);
        self::assertSame('main', $rowsByName['Canal 2']['servers'][0]['name']);
    }
}
