<?php

declare(strict_types=1);

namespace App\Compat;

/**
 * Respuestas compatibles con XUI.one 1.5.13, derivadas del contrato capturado
 * en docs/xui-replication/fuentes/api. No copia código del panel original:
 * solo reproduce las formas JSON observadas.
 */
final class XuiContract
{
    public const VERSION = '1.5.13';

    /**
     * @param array{username:string,password:string,exp_date:int|string,created_at:int|string,max_connections:int,is_trial?:int,active_cons?:int,status?:string,formats?:list<string>} $line
     * @param array{url:string,port:int|string,https_port:int|string,protocol?:string,rtmp_port?:int|string,timezone?:string} $server
     *
     * @return array<string, mixed>
     */
    public static function login(array $line, array $server, string $message = 'Welcome to XUI.one'): array
    {
        return [
            'user_info' => self::userInfo($line, $message),
            'server_info' => self::serverInfo($server),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function userInfo(array $line, string $message = 'Welcome to XUI.one'): array
    {
        return [
            'username' => (string) $line['username'],
            'password' => (string) $line['password'],
            'message' => $message,
            'auth' => 1,
            'status' => (string) ($line['status'] ?? 'Active'),
            'exp_date' => (string) $line['exp_date'],
            'is_trial' => (string) ($line['is_trial'] ?? 0),
            'active_cons' => (string) ($line['active_cons'] ?? 0),
            'created_at' => (string) $line['created_at'],
            'max_connections' => (string) $line['max_connections'],
            'allowed_output_formats' => array_values($line['formats'] ?? ['m3u8', 'ts', 'rtmp']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function serverInfo(array $server): array
    {
        return [
            'xui' => true,
            'version' => self::VERSION,
            'revision' => null,
            'url' => (string) $server['url'],
            'port' => (string) $server['port'],
            'https_port' => (string) $server['https_port'],
            'server_protocol' => (string) ($server['protocol'] ?? 'http'),
            'rtmp_port' => (string) ($server['rtmp_port'] ?? '8880'),
            'timestamp_now' => time(),
            'time_now' => gmdate('Y-m-d H:i:s'),
            'timezone' => (string) ($server['timezone'] ?? 'UTC'),
        ];
    }

    /**
     * @param list<array{id:int|string,name:string,parent_id?:int}> $categories
     *
     * @return list<array{category_id:string,category_name:string,parent_id:int}>
     */
    public static function liveCategories(array $categories): array
    {
        return array_map(static fn (array $category): array => [
            'category_id' => (string) $category['id'],
            'category_name' => (string) $category['name'],
            'parent_id' => (int) ($category['parent_id'] ?? 0),
        ], $categories);
    }

    /**
     * @param list<array{id:int|string,name:string,icon?:string,category_id:int|string,category_ids?:list<int>,added?:int|string,epg_channel_id?:?string,tv_archive?:int,tv_archive_duration?:int,direct_source?:string}> $streams
     *
     * @return list<array<string, mixed>>
     */
    public static function liveStreams(array $streams): array
    {
        return array_map(static fn (array $stream): array => [
            'num' => (int) $stream['id'],
            'name' => (string) $stream['name'],
            'stream_type' => 'live',
            'stream_id' => (int) $stream['id'],
            'stream_icon' => (string) ($stream['icon'] ?? ''),
            'epg_channel_id' => $stream['epg_channel_id'] ?? null,
            'added' => (string) ($stream['added'] ?? time()),
            'custom_sid' => '',
            'tv_archive' => (int) ($stream['tv_archive'] ?? 0),
            'direct_source' => (string) ($stream['direct_source'] ?? ''),
            'tv_archive_duration' => (int) ($stream['tv_archive_duration'] ?? 0),
            'category_id' => (string) $stream['category_id'],
            'category_ids' => array_values($stream['category_ids'] ?? [(int) $stream['category_id']]),
            'thumbnail' => '',
        ], $streams);
    }

    /**
     * @return array{epg_listings: list<mixed>}
     */
    public static function epgListings(): array
    {
        return ['epg_listings' => []];
    }

    /**
     * @param list<array{id:int|string,name:string,category_id:int|string}> $streams
     *
     * @return array<string, mixed>
     */
    public static function panelApi(array $line, array $server, array $categories, string $key = 'live'): array
    {
        $response = self::login($line, $server);
        $response['categories'] = [$key => self::liveCategories($categories)];
        $response['available_channels'] = [];

        return $response;
    }

    /**
     * @param list<array{id:int|string,name:string,title?:string,year?:int|string|null,icon?:string,rating?:int|float,rating_5based?:int|float,added?:int|string,plot?:string,cast?:string,director?:string,genre?:string,release_date?:string,youtube_trailer?:string,episode_run_time?:string,category_id:int|string,category_ids?:list<int>,container_extension?:string,direct_source?:string}> $streams
     *
     * @return list<array<string, mixed>>
     */
    public static function vodStreams(array $streams): array
    {
        $result = [];
        foreach ($streams as $index => $stream) {
            $result[] = [
                'num' => (int) ($stream['num'] ?? $index + 1),
                'name' => (string) $stream['name'],
                'title' => (string) ($stream['title'] ?? $stream['name']),
                'year' => $stream['year'] ?? null,
                'stream_type' => 'movie',
                'stream_id' => (int) $stream['id'],
                'stream_icon' => (string) ($stream['icon'] ?? ''),
                'rating' => $stream['rating'] ?? 0,
                'rating_5based' => $stream['rating_5based'] ?? 0,
                'added' => (string) ($stream['added'] ?? time()),
                'plot' => (string) ($stream['plot'] ?? ''),
                'cast' => (string) ($stream['cast'] ?? ''),
                'director' => (string) ($stream['director'] ?? ''),
                'genre' => (string) ($stream['genre'] ?? ''),
                'release_date' => (string) ($stream['release_date'] ?? ''),
                'youtube_trailer' => (string) ($stream['youtube_trailer'] ?? ''),
                'episode_run_time' => (string) ($stream['episode_run_time'] ?? ''),
                'category_id' => (string) $stream['category_id'],
                'category_ids' => array_values($stream['category_ids'] ?? [(int) $stream['category_id']]),
                'container_extension' => (string) ($stream['container_extension'] ?? 'mp4'),
                'custom_sid' => '',
                'direct_source' => (string) ($stream['direct_source'] ?? ''),
            ];
        }

        return $result;
    }

    /**
     * @param list<array{id:string,name:string,icon?:?string}> $channels
     * @param list<array{channel:string,start:string,stop:string,title:string,desc?:?string}> $programmes
     */
    public static function xmltv(array $channels, array $programmes): string
    {
        $xml = '<?xml version="1.0" encoding="utf-8" ?><!DOCTYPE tv SYSTEM "xmltv.dtd">' . "\n";
        $xml .= '<tv generator-info-name="XUI.one">' . "\n";

        foreach ($channels as $channel) {
            $icon = isset($channel['icon']) && $channel['icon'] !== null && $channel['icon'] !== ''
                ? '<icon src="' . self::escapeXml($channel['icon']) . '"/>'
                : '';
            $xml .= '  <channel id="' . self::escapeXml($channel['id']) . '"><display-name>'
                . self::escapeXml($channel['name']) . '</display-name>' . $icon . '</channel>' . "\n";
        }

        foreach ($programmes as $programme) {
            $xml .= '  <programme start="' . self::escapeXml($programme['start'])
                . '" stop="' . self::escapeXml($programme['stop'])
                . '" channel="' . self::escapeXml($programme['channel']) . '"><title>'
                . self::escapeXml($programme['title']) . '</title><desc>'
                . self::escapeXml((string) ($programme['desc'] ?? '')) . '</desc></programme>' . "\n";
        }

        return $xml . '</tv>';
    }

    private static function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param list<array{id:int|string,name:string,category?:string}> $streams
     */
    public static function playlist(array $streams, string $baseUrl, string $accessToken): string
    {
        $lines = [
            '#EXTM3U',
            '#EXT-X-SESSION-DATA:DATA-ID="com.xui.' . str_replace('.', '_', self::VERSION) . '"',
        ];

        foreach ($streams as $stream) {
            $name = (string) $stream['name'];
            $lines[] = sprintf(
                '#EXTINF:-1 xui-id="%d" tvg-id="" tvg-name="%s" tvg-logo="" group-title="%s",%s',
                (int) $stream['id'],
                $name,
                (string) ($stream['category'] ?? ''),
                $name,
            );
            $lines[] = sprintf('%s/live/%s/%d.ts', rtrim($baseUrl, '/'), $accessToken, (int) $stream['id']);
        }

        return implode("\n", $lines) . "\n";
    }
}
