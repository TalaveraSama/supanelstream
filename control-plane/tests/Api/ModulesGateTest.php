<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ModulesGateTest extends WebTestCase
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
     * @param array<string, string> $headers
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

    public function testCatalogGatingAndModuleEndpoints(): void
    {
        [$client] = $this->seed();
        $headers = $this->login($client);

        // Catalog lists the four known modules, none installed yet.
        $client->request('GET', '/api/v1/modules/catalog', [], [], $headers);
        self::assertResponseIsSuccessful();
        $catalog = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(4, $catalog['data']);
        $keys = array_column($catalog['data'], 'key');
        self::assertContains('astra', $keys);
        self::assertContains('flussonic', $keys);
        self::assertContains('xui-migration', $keys);
        self::assertContains('drm', $keys);
        foreach ($catalog['data'] as $entry) {
            self::assertFalse($entry['installed']);
        }

        // Every module endpoint is blocked while the module is not installed.
        $client->request('GET', '/api/v1/modules/astra/servers', [], [], $headers);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/api/v1/modules/flussonic/servers', [], [], $headers);
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/api/v1/modules/xui-migration/preview', [], [], $headers);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/api/v1/modules/drm/keys', [], [], $headers);
        self::assertResponseStatusCodeSame(403);

        // Installing astra unlocks its endpoints.
        $client->jsonRequest('POST', '/api/v1/modules', [
            'key' => 'astra',
            'name' => 'Astra (Cesbo)',
            'version' => '1.0.0',
        ], $headers);
        self::assertResponseStatusCodeSame(201);

        $client->request('GET', '/api/v1/modules/astra/servers', [], [], $headers);
        self::assertResponseIsSuccessful();
        $servers = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame([], $servers['servers']);

        // Astra server CRUD round-trip.
        $client->jsonRequest('POST', '/api/v1/modules/astra/servers', [
            'name' => 'edge-1',
            'url' => 'http://astra.test:8000',
            'user' => 'admin',
            'pass' => 'secret',
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $client->request('GET', '/api/v1/modules/astra/servers', [], [], $headers);
        $servers = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $servers['servers']);
        self::assertSame('edge-1', $servers['servers'][0]['name']);
        self::assertTrue($servers['servers'][0]['pass_set']);
        self::assertArrayNotHasKey('pass', $servers['servers'][0]);

        // Disabling the module blocks it again even though it stays installed.
        $modules = json_decode((string) (function () use ($client, $headers) {
            $client->request('GET', '/api/v1/modules', [], [], $headers);

            return $client->getResponse()->getContent();
        })(), true);
        $astraModule = $modules['data'][0];
        $client->request('PATCH', '/api/v1/modules/' . $astraModule['id'], [], [], $headers, json_encode(['enabled' => false]));
        self::assertResponseIsSuccessful();
        $client->request('GET', '/api/v1/modules/astra/servers', [], [], $headers);
        self::assertResponseStatusCodeSame(403);

        // Re-enable and install drm: keys CRUD + public HLS key delivery.
        $client->request('PATCH', '/api/v1/modules/' . $astraModule['id'], [], [], $headers, json_encode(['enabled' => true]));
        self::assertResponseIsSuccessful();

        $client->jsonRequest('POST', '/api/v1/modules', [
            'key' => 'drm',
            'name' => 'DRM',
            'version' => '1.0.0',
        ], $headers);
        self::assertResponseStatusCodeSame(201);

        $client->request('GET', '/api/v1/modules/drm/keys', [], [], $headers);
        self::assertResponseIsSuccessful();

        $client->jsonRequest('POST', '/api/v1/modules/drm/keys', [
            'name' => 'live-1',
            'algo' => 'aes128',
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $key = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(32, strlen($key['kid']));
        self::assertNotEmpty($key['hls_key_url']);

        // Anonymous players: bad signature is rejected, valid signature returns the raw key.
        $client->request('GET', '/api/v1/modules/drm/hls-key/' . $key['kid']);
        self::assertResponseStatusCodeSame(403);

        $secret = (string) ($_ENV['STREAM_GRANT_SECRET'] ?? $_SERVER['STREAM_GRANT_SECRET'] ?? '');
        self::assertNotSame('', $secret);
        $exp = time() + 3600;
        $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $key['kid'] . '|' . $exp, $secret, true)), '+/', '-_'), '=');
        $client->request('GET', sprintf('/api/v1/modules/drm/hls-key/%s?e=%d&s=%s', $key['kid'], $exp, $sig));
        self::assertResponseIsSuccessful();
        self::assertSame(16, strlen((string) $client->getResponse()->getContent()));

        // Expired signature is rejected.
        $past = time() - 10;
        $sigPast = rtrim(strtr(base64_encode(hash_hmac('sha256', $key['kid'] . '|' . $past, $secret, true)), '+/', '-_'), '=');
        $client->request('GET', sprintf('/api/v1/modules/drm/hls-key/%s?e=%d&s=%s', $key['kid'], $past, $sigPast));
        self::assertResponseStatusCodeSame(403);
    }
}
