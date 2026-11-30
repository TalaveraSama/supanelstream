<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\EpgChannel;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * XUI-style stream editor: Advanced/Map/EPG/RTMP fields, validation and the
 * ffprobe-backed map probe endpoint.
 */
final class StreamsEditorTest extends WebTestCase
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

    public function testEditorFieldsRoundTripAndValidation(): void
    {
        [$client, $em] = $this->seed();
        $headers = $this->login($client);

        $tenant = $em->getRepository(Tenant::class)->findOneBy(['slug' => 'demo']);
        self::assertInstanceOf(Tenant::class, $tenant);
        $channel = new EpgChannel($tenant, 'futura.ni', 'Futura TV');
        $em->persist($channel);
        $em->flush();
        $channelId = $channel->id()->toRfc4122();

        // Create with the full XUI editor payload.
        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'Futura TV',
            'kind' => 'live',
            'source_url' => 'https://origin.example.com/live.m3u8',
            'notes' => 'Canal principal',
            'user_agent' => 'VLC/3.0',
            'http_proxy' => 'http://proxy.example.com:3128',
            'cookie' => 'session=abc',
            'headers' => "Referer: https://origin.example.com/",
            'custom_map' => '-map 0:0 -map 0:1',
            'auto_restart_at' => '06:00',
            'rtmp_push_url' => 'rtmp://live.example.com/app/key',
            'epg_offset_minutes' => 60,
            'epg_channel_id' => $channelId,
            'options' => [
                'generate_pts' => true,
                'fps_threshold' => 80,
                'probesize' => 256000,
                'evil_key' => 'drop-me',
            ],
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $stream = json_decode((string) $client->getResponse()->getContent(), true);

        self::assertSame('Canal principal', $stream['notes']);
        self::assertSame('VLC/3.0', $stream['user_agent']);
        self::assertSame('http://proxy.example.com:3128', $stream['http_proxy']);
        self::assertSame('session=abc', $stream['cookie']);
        self::assertSame('-map 0:0 -map 0:1', $stream['custom_map']);
        self::assertSame('06:00', $stream['auto_restart_at']);
        self::assertSame('rtmp://live.example.com/app/key', $stream['rtmp_push_url']);
        self::assertSame(60, $stream['epg_offset_minutes']);
        self::assertSame($channelId, $stream['epg_channel_id']);
        self::assertTrue($stream['options']['generate_pts']);
        self::assertSame(80, $stream['options']['fps_threshold']);
        self::assertArrayNotHasKey('evil_key', $stream['options']);
        $id = $stream['id'];

        // Validation rejections.
        $invalid = [
            ['custom_map' => 'rm -rf /'],
            ['rtmp_push_url' => 'http://not-rtmp.example.com'],
            ['auto_restart_at' => '25:00'],
            ['http_proxy' => 'ftp://proxy.example.com'],
            ['epg_offset_minutes' => 99999],
            ['epg_channel_id' => '018f0000-0000-7000-8000-000000000009'],
        ];
        foreach ($invalid as $patch) {
            $client->jsonRequest('PATCH', '/api/v1/streams/' . $id, $patch, $headers);
            self::assertResponseStatusCodeSame(422, json_encode($patch));
        }

        // Detach the EPG channel.
        $client->jsonRequest('PATCH', '/api/v1/streams/' . $id, ['epg_channel_id' => null], $headers);
        self::assertResponseIsSuccessful();
        $updated = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertNull($updated['epg_channel_id']);

        // Map probe: ffprobe is absent or the origin is unreachable — either
        // way the endpoint must answer with a structured problem, not a crash.
        $client->request('POST', '/api/v1/streams/' . $id . '/map/probe', [], [], $headers);
        self::assertContains($client->getResponse()->getStatusCode(), [422, 503]);
        $problem = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertNotEmpty($problem['detail']);
    }
}
