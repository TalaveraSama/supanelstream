<?php

declare(strict_types=1);

namespace App\Tests\Compat;

use App\Compat\XuiContract;
use PHPUnit\Framework\TestCase;

final class XuiContractTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures/xui/';

    public function testLoginMatchesCapturedContract(): void
    {
        $expected = $this->fixture('login.json');
        $user = $expected['user_info'];
        $server = $expected['server_info'];

        $actual = XuiContract::login(
            [
                'username' => $user['username'],
                'password' => $user['password'],
                'exp_date' => $user['exp_date'],
                'created_at' => $user['created_at'],
                'max_connections' => $user['max_connections'],
                'is_trial' => $user['is_trial'],
                'active_cons' => $user['active_cons'],
                'status' => $user['status'],
                'formats' => $user['allowed_output_formats'],
            ],
            [
                'url' => $server['url'],
                'port' => $server['port'],
                'https_port' => $server['https_port'],
                'protocol' => $server['server_protocol'],
                'rtmp_port' => $server['rtmp_port'],
                'timezone' => $server['timezone'],
            ],
        );

        $this->assertShape($expected, $actual);
        self::assertSame($user, $actual['user_info']);

        foreach (['xui', 'version', 'revision', 'url', 'port', 'https_port', 'server_protocol', 'rtmp_port', 'timezone'] as $key) {
            self::assertSame($server[$key], $actual['server_info'][$key], $key);
        }
        self::assertIsInt($actual['server_info']['timestamp_now']);
    }

    public function testLiveCategoriesMatchCapturedContract(): void
    {
        $expected = $this->fixture('live_categories.json');
        $actual = XuiContract::liveCategories(array_map(
            static fn (array $category): array => [
                'id' => $category['category_id'],
                'name' => $category['category_name'],
                'parent_id' => $category['parent_id'],
            ],
            $expected,
        ));

        self::assertSame($expected, $actual);
    }

    public function testLiveStreamsMatchCapturedContract(): void
    {
        $expected = $this->fixture('live_streams.json');
        $actual = XuiContract::liveStreams(array_map(
            static fn (array $stream): array => [
                'id' => $stream['stream_id'],
                'name' => $stream['name'],
                'icon' => $stream['stream_icon'],
                'category_id' => $stream['category_id'],
                'category_ids' => $stream['category_ids'],
                'added' => $stream['added'],
                'epg_channel_id' => $stream['epg_channel_id'],
                'tv_archive' => $stream['tv_archive'],
                'tv_archive_duration' => $stream['tv_archive_duration'],
                'direct_source' => $stream['direct_source'],
            ],
            $expected,
        ));

        self::assertSame($expected, $actual);
    }

    public function testVodStreamsMatchCapturedContract(): void
    {
        $expected = $this->fixture('vod_streams.json');
        $actual = XuiContract::vodStreams(array_map(
            static fn (array $stream): array => [
                'id' => $stream['stream_id'],
                'name' => $stream['name'],
                'title' => $stream['title'],
                'year' => $stream['year'],
                'icon' => $stream['stream_icon'],
                'rating' => $stream['rating'],
                'rating_5based' => $stream['rating_5based'],
                'added' => $stream['added'],
                'plot' => $stream['plot'],
                'cast' => $stream['cast'],
                'director' => $stream['director'],
                'genre' => $stream['genre'],
                'release_date' => $stream['release_date'],
                'youtube_trailer' => $stream['youtube_trailer'],
                'episode_run_time' => $stream['episode_run_time'],
                'category_id' => $stream['category_id'],
                'category_ids' => $stream['category_ids'],
                'container_extension' => $stream['container_extension'],
                'direct_source' => $stream['direct_source'],
            ],
            $expected,
        ));

        self::assertSame($expected, $actual);
    }

    public function testEpgListingsMatchCapturedContract(): void    {
        self::assertSame($this->fixture('epg.json'), XuiContract::epgListings());
    }

    public function testPanelApiMatchesCapturedContract(): void
    {
        $expected = $this->fixture('panel_api.json');
        $user = $expected['user_info'];
        $server = $expected['server_info'];
        $categories = $expected['categories']['live'];

        $actual = XuiContract::panelApi(
            [
                'username' => $user['username'],
                'password' => $user['password'],
                'exp_date' => $user['exp_date'],
                'created_at' => $user['created_at'],
                'max_connections' => $user['max_connections'],
                'is_trial' => $user['is_trial'],
                'active_cons' => $user['active_cons'],
                'status' => $user['status'],
                'formats' => $user['allowed_output_formats'],
            ],
            [
                'url' => $server['url'],
                'port' => $server['port'],
                'https_port' => $server['https_port'],
                'protocol' => $server['server_protocol'],
                'rtmp_port' => $server['rtmp_port'],
                'timezone' => $server['timezone'],
            ],
            array_map(
                static fn (array $category): array => [
                    'id' => $category['category_id'],
                    'name' => $category['category_name'],
                    'parent_id' => $category['parent_id'],
                ],
                $categories,
            ),
        );

        $this->assertShape($expected, $actual);
        self::assertSame($categories, $actual['categories']['live']);
        self::assertSame([], $actual['available_channels']);
    }

    public function testXmltvEmptyMatchesCapturedContract(): void
    {
        self::assertSame($this->normalize($this->raw('xmltv-empty.xml')), $this->normalize(XuiContract::xmltv([], [])));
    }

    public function testPlaylistMatchesCapturedContract(): void    {
        $actual = XuiContract::playlist(
            [['id' => 1, 'name' => 'LAB LOOP', 'category' => 'LAB']],
            'http://192.168.1.34:80',
            '2d3a95bc2990499c157744b3fc11acaf',
        );

        self::assertSame($this->normalize($this->raw('playlist.m3u')), $this->normalize($actual));
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode($this->raw($name), true, 512, JSON_THROW_ON_ERROR);
    }

    private function raw(string $name): string
    {
        $contents = file_get_contents(self::FIXTURES . $name);
        self::assertIsString($contents, $name);

        return $contents;
    }

    private function normalize(string $value): string
    {
        return rtrim(str_replace("\r\n", "\n", $value));
    }

    private function assertShape(array $expected, array $actual, string $path = '$'): void
    {
        self::assertSame(array_keys($expected), array_keys($actual), $path);

        foreach ($expected as $key => $value) {
            $actualValue = $actual[$key];
            if (is_array($value) && is_array($actualValue)) {
                if (array_is_list($value)) {
                    if ($value === []) {
                        continue;
                    }
                    self::assertNotEmpty($actualValue, $path . '.' . $key);
                    if (is_array($value[0])) {
                        $this->assertShape($value[0], $actualValue[0], $path . '.' . $key . '[0]');
                    } else {
                        self::assertSame(get_debug_type($value[0]), get_debug_type($actualValue[0]), $path . '.' . $key . '[0]');
                    }
                } else {
                    $this->assertShape($value, $actualValue, $path . '.' . $key);
                }
                continue;
            }

            self::assertSame(get_debug_type($value), get_debug_type($actualValue), $path . '.' . $key);
        }
    }
}
