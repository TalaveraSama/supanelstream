<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AuthAndLinesTest extends WebTestCase
{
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

    public function testLoginAndLineLifecycle(): void
    {
        [$client] = $this->seed();

        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        self::assertResponseIsSuccessful();
        $login = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertIsArray($login);
        self::assertArrayHasKey('access_token', $login);

        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];

        $client->request('GET', '/api/v1/auth/me', [], [], $headers);
        self::assertResponseIsSuccessful();
        $me = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('owner@example.com', $me['email']);
        self::assertSame('owner', $me['role']);

        $client->jsonRequest('POST', '/api/v1/lines', [
            'username' => 'line-demo',
            'password' => 'line-secret-123',
            'max_connections' => 2,
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $created = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('line-demo', $created['username']);
        self::assertSame('active', $created['status']);
        self::assertArrayHasKey('secret', $created);

        $client->request('GET', '/api/v1/lines', [], [], $headers);
        self::assertResponseIsSuccessful();
        $list = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(1, $list['meta']['total']);

        $client->request('PATCH', '/api/v1/lines/' . $created['id'], [], [], $headers, json_encode([
            'max_connections' => 5,
        ]));
        self::assertResponseIsSuccessful();
        $updated = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(5, $updated['max_connections']);

        $client->request('DELETE', '/api/v1/lines/' . $created['id'], [], [], $headers);
        self::assertResponseStatusCodeSame(204);
    }

    public function testRejectsInvalidCredentials(): void
    {
        [$client] = $this->seed();

        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'wrong',
        ]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testStreamLifecycle(): void
    {
        [$client] = $this->seed();
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $login = json_decode((string) $client->getResponse()->getContent(), true);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];

        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'Demo Live',
            'kind' => 'live',
            'source_url' => 'https://origin.example.com/live.m3u8',
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $stream = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('Demo Live', $stream['name']);
        self::assertSame('live', $stream['kind']);

        $client->request('GET', '/api/v1/streams', [], [], $headers);
        self::assertResponseIsSuccessful();
        $list = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(1, $list['meta']['total']);

        $client->request('PATCH', '/api/v1/streams/' . $stream['id'], [], [], $headers, json_encode([
            'name' => 'Demo Live Renamed',
            'enabled' => false,
        ]));
        self::assertResponseIsSuccessful();
        $updated = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('Demo Live Renamed', $updated['name']);
        self::assertFalse($updated['enabled']);

        $client->request('DELETE', '/api/v1/streams/' . $stream['id'], [], [], $headers);
        self::assertResponseStatusCodeSame(204);
    }

    public function testStreamGrant(): void
    {
        [$client] = $this->seed();
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $login = json_decode((string) $client->getResponse()->getContent(), true);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];

        $client->jsonRequest('POST', '/api/v1/lines', [
            'username' => 'grant-line',
            'password' => 'grant-secret-123',
        ], $headers);
        $line = json_decode((string) $client->getResponse()->getContent(), true);

        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'Grant Stream',
            'kind' => 'live',
            'source_url' => 'https://origin.example.com/live.m3u8',
        ], $headers);
        $stream = json_decode((string) $client->getResponse()->getContent(), true);

        $client->jsonRequest('POST', '/api/v1/streams/' . $stream['id'] . '/grants', [
            'line_id' => $line['id'],
        ], $headers);

        self::assertResponseStatusCodeSame(201);
        $grant = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertStringContainsString('/v1/playlists/', $grant['url']);
        self::assertArrayHasKey('session_id', $grant);

        $client->request('POST', '/api/v1/streams/' . $stream['id'] . '/test-grant', [], [], $headers);
        self::assertResponseStatusCodeSame(201);
        $testGrant = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertStringContainsString('/v1/playlists/', $testGrant['url']);
    }

    public function testXtreamCompatibilityAdapter(): void
    {
        [$client] = $this->seed();
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $login = json_decode((string) $client->getResponse()->getContent(), true);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];

        $client->jsonRequest('POST', '/api/v1/lines', [
            'username' => 'xc-line',
            'password' => 'xc-secret-123',
        ], $headers);
        $line = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $line['access_token']);

        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'XC Live',
            'kind' => 'live',
            'source_url' => 'https://origin.example.com/live.m3u8',
        ], $headers);
        $stream = json_decode((string) $client->getResponse()->getContent(), true);

        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'XC Movie',
            'kind' => 'movie',
            'source_url' => 'https://origin.example.com/movie.mp4',
        ], $headers);
        $movie = json_decode((string) $client->getResponse()->getContent(), true);

        $client->request('GET', '/player_api.php?username=xc-line&password=xc-secret-123');
        self::assertResponseIsSuccessful();
        $loginPayload = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(1, $loginPayload['user_info']['auth']);
        self::assertTrue($loginPayload['server_info']['xui']);
        self::assertSame('1.5.13', $loginPayload['server_info']['version']);
        self::assertSame(['m3u8', 'ts', 'rtmp'], $loginPayload['user_info']['allowed_output_formats']);

        $client->request('GET', '/player_api.php?username=xc-line&password=xc-secret-123&action=get_live_categories');
        self::assertResponseIsSuccessful();
        $categories = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame([['category_id' => '1', 'category_name' => 'Live', 'parent_id' => 0]], $categories);

        $client->request('GET', '/panel_api.php?username=xc-line&password=xc-secret-123');
        self::assertResponseIsSuccessful();
        $panel = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertTrue($panel['server_info']['xui']);
        self::assertSame('Live', $panel['categories']['live'][0]['category_name']);
        self::assertSame([], $panel['available_channels']);

        $client->request('GET', '/player_api.php?username=xc-line&password=xc-secret-123&action=get_live_streams');
        self::assertResponseIsSuccessful();
        $live = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $live);
        self::assertSame('XC Live', $live[0]['name']);
        self::assertSame([1], $live[0]['category_ids']);
        self::assertSame('', $live[0]['thumbnail']);

        $client->request('GET', '/xmltv.php?username=xc-line&password=xc-secret-123');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('generator-info-name="XUI.one"', (string) $client->getResponse()->getContent());

        $client->request('GET', '/get.php?username=xc-line&password=xc-secret-123&type=m3u_plus&output=ts');
        self::assertResponseIsSuccessful();
        $playlist = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('#EXTM3U', $playlist);
        self::assertStringContainsString('#EXT-X-SESSION-DATA:DATA-ID="com.xui.1_5_13"', $playlist);
        self::assertMatchesRegularExpression('#/live/[a-f0-9]{32}/' . $stream['xtream_id'] . '\.ts#', $playlist);
        self::assertMatchesRegularExpression('#/movie/[a-f0-9]{32}/' . $movie['xtream_id'] . '\.mp4#', $playlist);
        preg_match('#/(?:live|movie)/([a-f0-9]{32})/#', $playlist, $matches);
        $accessToken = $matches[1] ?? '';

        $client->request('GET', '/live/' . $accessToken . '/' . $stream['xtream_id'] . '.ts');
        self::assertResponseStatusCodeSame(302);
        self::assertStringContainsString('/v1/playlists/', (string) $client->getResponse()->headers->get('Location'));

        $client->request('GET', '/live/xc-line/xc-secret-123/' . $stream['xtream_id'] . '.ts');
        self::assertResponseStatusCodeSame(302);
        self::assertStringContainsString('/v1/playlists/', (string) $client->getResponse()->headers->get('Location'));

        $client->request('GET', '/movie/' . $accessToken . '/' . $movie['xtream_id'] . '.mp4');
        self::assertResponseStatusCodeSame(302);
        self::assertStringContainsString('movie.mp4', (string) $client->getResponse()->headers->get('Location'));
    }

    public function testSeriesEpisodesAndS3Grant(): void
    {
        [$client] = $this->seed();
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $login = json_decode((string) $client->getResponse()->getContent(), true);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];

        $client->jsonRequest('POST', '/api/v1/lines', [
            'username' => 'series-line',
            'password' => 'series-secret-123',
        ], $headers);
        $line = json_decode((string) $client->getResponse()->getContent(), true);

        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'Demo Series',
            'kind' => 'series',
            'source_url' => 's3://vod/series/demo.m3u8',
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $series = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('series', $series['kind']);

        $client->jsonRequest('POST', '/api/v1/streams/' . $series['id'] . '/episodes', [
            'season_num' => 1,
            'episode_num' => 1,
            'title' => 'Pilot',
            'source_url' => 's3://vod/series/s01e01.mp4',
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $episode = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('Pilot', $episode['title']);

        $client->request('GET', '/api/v1/streams/' . $series['id'] . '/episodes', [], [], $headers);
        self::assertResponseIsSuccessful();
        $episodes = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $episodes['data']);

        $client->jsonRequest('POST', '/api/v1/streams/' . $series['id'] . '/episodes', [
            'season_num' => 1,
            'episode_num' => 1,
            'title' => 'Duplicate',
            'source_url' => 's3://vod/series/duplicate.mp4',
        ], $headers);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('POST', '/api/v1/streams/' . $series['id'] . '/grants', [
            'line_id' => $line['id'],
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $grant = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertStringContainsString('/v1/playlists/', $grant['url']);

        $client->jsonRequest('POST', '/api/v1/storage/uploads', [
            'filename' => 'movie.mp4',
            'content_type' => 'video/mp4',
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $upload = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertArrayHasKey('url', $upload);
        self::assertArrayHasKey('key', $upload);

        $client->request('GET', '/player_api.php?username=series-line&password=series-secret-123&action=get_series');
        self::assertResponseIsSuccessful();
        $compatSeries = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $compatSeries);

        $client->request('GET', '/player_api.php?username=series-line&password=series-secret-123&action=get_series_info&series_id=' . $series['id']);
        self::assertResponseIsSuccessful();
        $info = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $info['episodes']['1']);

        $client->request('GET', '/get.php?username=series-line&password=series-secret-123&type=m3u_plus&output=ts');
        self::assertResponseIsSuccessful();
        preg_match('#/(?:live|movie|series)/([a-f0-9]{32})/#', (string) $client->getResponse()->getContent(), $matches);

        $client->request('GET', '/series/' . ($matches[1] ?? '') . '/' . $episode['id'] . '.mp4');
        self::assertResponseStatusCodeSame(302);
    }

    public function testEpgImportAndBouquet(): void
    {
        [$client] = $this->seed();
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $login = json_decode((string) $client->getResponse()->getContent(), true);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];

        $client->jsonRequest('POST', '/api/v1/lines', [
            'username' => 'epg-line',
            'password' => 'epg-secret-123',
        ], $headers);
        $line = json_decode((string) $client->getResponse()->getContent(), true);

        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'EPG Channel',
            'kind' => 'live',
            'source_url' => 'https://origin.example.com/live.m3u8',
        ], $headers);
        $stream = json_decode((string) $client->getResponse()->getContent(), true);

        $xmltv = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<tv>
  <channel id="galaxya.tv"><display-name>Galaxya TV</display-name><icon src="https://img.example.com/g.png"/></channel>
  <programme start="{{START}}" stop="{{STOP}}" channel="galaxya.tv">
    <title>Morning News</title><desc>News bulletin</desc>
  </programme>
</tv>
XML;

        $xmltv = str_replace('{{START}}', (new \DateTimeImmutable('+1 hour'))->format('YmdHis O'), $xmltv);
        $xmltv = str_replace('{{STOP}}', (new \DateTimeImmutable('+2 hours'))->format('YmdHis O'), $xmltv);

        $client->request(
            'POST',
            '/api/v1/epg/import',
            [],
            [],
            $headers + ['CONTENT_TYPE' => 'application/xml'],
            $xmltv
        );
        self::assertResponseIsSuccessful();
        $import = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(1, $import['data']['channels']);
        self::assertSame(1, $import['data']['programmes']);

        $client->request('GET', '/api/v1/epg/channels', [], [], $headers);
        self::assertResponseIsSuccessful();
        $channels = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $channels['data']);

        $client->request('GET', '/api/v1/epg/programmes', [], [], $headers);
        self::assertResponseIsSuccessful();
        $programmeList = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $programmeList['data']);

        $client->request('GET', '/xmltv.php?username=epg-line&password=epg-secret-123');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Morning News', (string) $client->getResponse()->getContent());

        $client->jsonRequest('POST', '/api/v1/bouquets', [
            'name' => 'Basic',
            'description' => 'Basic bouquet',
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $bouquet = json_decode((string) $client->getResponse()->getContent(), true);

        $client->jsonRequest('POST', '/api/v1/bouquets/' . $bouquet['id'] . '/streams', [
            'stream_id' => $stream['id'],
        ], $headers);
        self::assertResponseIsSuccessful();
        $updated = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $updated['streams']);
    }

    public function testResellerCreditWallet(): void
    {
        [$client] = $this->seed();
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $login = json_decode((string) $client->getResponse()->getContent(), true);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];

        $client->jsonRequest('POST', '/api/v1/resellers', [
            'email' => 'reseller@example.com',
            'password' => 'reseller-secret-123',
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $reseller = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(0, $reseller['credit_cents']);

        $client->jsonRequest('POST', '/api/v1/resellers/' . $reseller['id'] . '/credit', [
            'amount_cents' => 1000,
            'description' => 'Initial credit',
        ], $headers);
        self::assertResponseIsSuccessful();

        $client->jsonRequest('POST', '/api/v1/resellers/' . $reseller['id'] . '/debit', [
            'amount_cents' => 400,
            'description' => 'Line renewal',
        ], $headers);
        self::assertResponseIsSuccessful();
        $afterDebit = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(600, $afterDebit['credit_cents']);

        $client->request('GET', '/api/v1/resellers/' . $reseller['id'] . '/wallet', [], [], $headers);
        self::assertResponseIsSuccessful();
        $wallet = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(600, $wallet['balance_cents']);
        self::assertCount(2, $wallet['transactions']);
    }

    public function testPlanInvoiceAndPayment(): void
    {
        [$client] = $this->seed();
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $login = json_decode((string) $client->getResponse()->getContent(), true);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];

        $client->jsonRequest('POST', '/api/v1/resellers', [
            'email' => 'billing@example.com',
            'password' => 'billing-secret-123',
        ], $headers);
        $reseller = json_decode((string) $client->getResponse()->getContent(), true);
        $client->jsonRequest('POST', '/api/v1/resellers/' . $reseller['id'] . '/credit', [
            'amount_cents' => 1000,
        ], $headers);

        $client->jsonRequest('POST', '/api/v1/plans', [
            'name' => 'Monthly',
            'price_cents' => 500,
            'duration_days' => 30,
            'max_connections' => 2,
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $plan = json_decode((string) $client->getResponse()->getContent(), true);

        $client->jsonRequest('POST', '/api/v1/invoices', [
            'reseller_id' => $reseller['id'],
            'plan_id' => $plan['id'],
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $invoice = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('draft', $invoice['status']);

        $client->request('POST', '/api/v1/invoices/' . $invoice['id'] . '/pay', [], [], $headers);
        self::assertResponseIsSuccessful();
        $paid = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('paid', $paid['status']);

        $client->request('GET', '/api/v1/resellers/' . $reseller['id'] . '/wallet', [], [], $headers);
        $wallet = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(500, $wallet['balance_cents']);
        self::assertCount(2, $wallet['transactions']);
    }

    public function testResellerOwnershipAndBouquetFilter(): void
    {
        [$client] = $this->seed();
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $ownerLogin = json_decode((string) $client->getResponse()->getContent(), true);
        $ownerHeaders = ['HTTP_AUTHORIZATION' => 'Bearer ' . $ownerLogin['access_token']];

        $client->jsonRequest('POST', '/api/v1/resellers', [
            'email' => 'owner-reseller@example.com',
            'password' => 'reseller-secret-123',
        ], $ownerHeaders);
        $reseller = json_decode((string) $client->getResponse()->getContent(), true);

        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner-reseller@example.com',
            'password' => 'reseller-secret-123',
        ]);
        $resellerLogin = json_decode((string) $client->getResponse()->getContent(), true);
        $resellerHeaders = ['HTTP_AUTHORIZATION' => 'Bearer ' . $resellerLogin['access_token']];

        $client->jsonRequest('POST', '/api/v1/lines', [
            'username' => 'owned-line',
            'password' => 'owned-secret-123',
        ], $resellerHeaders);
        self::assertResponseStatusCodeSame(201);
        $line = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame($reseller['id'], $line['owner_id']);

        $client->request('GET', '/api/v1/lines', [], [], $resellerHeaders);
        $resellerLines = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(1, $resellerLines['meta']['total']);

        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'Bouquet Stream',
            'kind' => 'live',
            'source_url' => 'https://origin.example.com/in-bouquet.m3u8',
        ], $ownerHeaders);
        $inBouquet = json_decode((string) $client->getResponse()->getContent(), true);
        $client->jsonRequest('POST', '/api/v1/streams', [
            'name' => 'Outside Stream',
            'kind' => 'live',
            'source_url' => 'https://origin.example.com/outside.m3u8',
        ], $ownerHeaders);
        $outside = json_decode((string) $client->getResponse()->getContent(), true);

        $client->jsonRequest('POST', '/api/v1/bouquets', ['name' => 'Line Bouquet'], $ownerHeaders);
        $bouquet = json_decode((string) $client->getResponse()->getContent(), true);
        $client->jsonRequest('POST', '/api/v1/bouquets/' . $bouquet['id'] . '/streams', [
            'stream_id' => $inBouquet['id'],
        ], $ownerHeaders);

        $client->jsonRequest('POST', '/api/v1/lines/' . $line['id'] . '/bouquets', [
            'bouquet_id' => $bouquet['id'],
        ], $ownerHeaders);
        self::assertResponseIsSuccessful();

        $client->request('GET', '/player_api.php?username=owned-line&password=owned-secret-123&action=get_live_streams');
        self::assertResponseIsSuccessful();
        $live = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $live);
        self::assertSame('Bouquet Stream', $live[0]['name']);
        self::assertNotSame($outside['name'], $live[0]['name']);

        $client->request('GET', '/get.php?username=owned-line&password=owned-secret-123&type=m3u_plus&output=ts');
        self::assertResponseIsSuccessful();
        preg_match('#/live/([a-f0-9]{32})/#', (string) $client->getResponse()->getContent(), $matches);

        $client->request('GET', '/live/' . ($matches[1] ?? '') . '/' . $outside['xtream_id'] . '.ts');
        self::assertResponseStatusCodeSame(404);
    }

    public function testSettingsAndLibraryScanner(): void
    {
        [$client] = $this->seed();
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $login = json_decode((string) $client->getResponse()->getContent(), true);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];

        $root = sys_get_temp_dir() . '/fpc-library-' . bin2hex(random_bytes(5));
        mkdir($root . '/Movies', 0777, true);
        mkdir($root . '/Series/Demo/Season 01', 0777, true);
        file_put_contents($root . '/Movies/Inception.2010.strm', 'https://origin.example.com/inception.m3u8');
        file_put_contents($root . '/Series/Demo/Season 01/Demo.S01E01.strm', 'https://origin.example.com/s01e01.m3u8');

        $client->jsonRequest('PUT', '/api/v1/settings/ffmpeg', [
            'binary' => '/usr/bin/ffmpeg',
            'probe' => '/usr/bin/ffprobe',
            'hwaccel' => 'none',
            'threads' => 0,
            'tmp_dir' => '/tmp',
        ], $headers);
        self::assertResponseIsSuccessful();

        // Configure library roots via the settings storage directly
        $client->jsonRequest('POST', '/api/v1/library/scan', [
            'path' => $root,
            'dry_run' => true,
            'enrich' => false,
        ], $headers);
        self::assertResponseIsSuccessful();
        $dry = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(2, $dry['data']['scanned']);
        self::assertSame(1, $dry['data']['movies']);
        self::assertSame(1, $dry['data']['series']);
        self::assertSame(1, $dry['data']['episodes']);

        $client->jsonRequest('POST', '/api/v1/library/scan', [
            'path' => $root,
            'dry_run' => false,
            'enrich' => false,
        ], $headers);
        self::assertResponseIsSuccessful();

        $client->request('GET', '/api/v1/streams?per_page=100', [], [], $headers);
        $streams = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(2, $streams['data']);

        $this->removeTree($root);
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }

    public function testUsersList(): void
    {
        [$client] = $this->seed();
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $login = json_decode((string) $client->getResponse()->getContent(), true);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];

        $client->request('GET', '/api/v1/users?per_page=15', [], [], $headers);
        self::assertResponseIsSuccessful();
        $users = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $users['data']);
        self::assertSame('owner', $users['data'][0]['role']);
        self::assertSame(1, $users['meta']['total']);
    }

    public function testModulesTranscodeProfilesAndFfmpeg(): void
    {
        [$client] = $this->seed();
        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $login = json_decode((string) $client->getResponse()->getContent(), true);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token']];

        // Modules
        $client->jsonRequest('POST', '/api/v1/modules', [
            'key' => 'test-module',
            'name' => 'Test Module',
            'version' => '1.2.3',
            'config' => ['foo' => 'bar'],
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $module = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('test-module', $module['key']);
        self::assertSame('Test Module', $module['name']);

        $client->request('GET', '/api/v1/modules', [], [], $headers);
        self::assertResponseIsSuccessful();
        $modules = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $modules['data']);

        $client->jsonRequest('PATCH', '/api/v1/modules/' . $module['id'], ['enabled' => false], $headers);
        self::assertResponseIsSuccessful();
        $disabled = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertFalse($disabled['enabled']);

        // Transcode profile
        $client->jsonRequest('POST', '/api/v1/transcode-profiles', [
            'name' => '720p H264',
            'video_codec' => 'libx264',
            'video_preset' => 'veryfast',
            'video_crf' => 23,
            'audio_codec' => 'aac',
            'audio_bitrate' => '128k',
            'audio_channels' => 2,
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $profile = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('720p H264', $profile['name']);

        // FFmpeg settings
        $client->jsonRequest('PUT', '/api/v1/settings/ffmpeg', [
            'binary' => '/usr/bin/ffmpeg',
            'probe' => '/usr/bin/ffprobe',
            'hwaccel' => 'none',
            'threads' => 2,
            'tmp_dir' => '/tmp',
        ], $headers);
        self::assertResponseIsSuccessful();
        $ffmpeg = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('/usr/bin/ffmpeg', $ffmpeg['binary']);
        self::assertSame(2, $ffmpeg['threads']);
    }

    public function testTenantIsolationOnLineLookup(): void
    {
        [$client, $em] = $this->seed();
        $otherTenant = new Tenant('Other', 'other');
        $em->persist($otherTenant);
        $em->flush();

        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
        $login = json_decode((string) $client->getResponse()->getContent(), true);

        $client->request('GET', '/api/v1/lines/00000000-0000-7000-8000-000000000001', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $login['access_token'],
        ]);
        self::assertResponseStatusCodeSame(404);
    }
}
