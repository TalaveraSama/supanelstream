<?php

declare(strict_types=1);

namespace App\Controller\Compat;

use App\Compat\XuiContract;
use App\Entity\Line;
use App\Entity\LineBouquet;
use App\Entity\BouquetItem;
use App\Entity\Stream;
use App\Streaming\StreamGrantService;
use App\Service\TimeshiftTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Xtream compatibility adapter. This is an edge contract: the rest of the
 * application uses tenant-scoped JSON APIs and signed grants.
 */
final class XtreamController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StreamGrantService $grants,
        private readonly TimeshiftTokenService $timeshiftTokens,
        private readonly string $timeshiftDir,
    ) {
    }

    #[Route('/player_api.php', name: 'xtream_player_api', methods: ['GET'])]
    public function playerApi(Request $request): JsonResponse
    {
        $line = $this->line($request);
        if ($line === null) {
            return new JsonResponse(['user_info' => ['auth' => 0, 'status' => 'Invalid credentials']]);
        }

        $action = (string) $request->query->get('action', '');
        if ($action === '') {
            return new JsonResponse($this->loginPayload($request, $line));
        }

        return new JsonResponse(match ($action) {
            'get_live_categories' => XuiContract::liveCategories([['id' => 1, 'name' => 'Live', 'parent_id' => 0]]),
            'get_live_streams' => $this->liveStreams($line),
            'get_vod_categories' => [['category_id' => '1', 'category_name' => 'VOD', 'parent_id' => 0]],
            'get_vod_streams' => $this->vodStreams($line),
            'get_series_categories' => [['category_id' => '1', 'category_name' => 'Series', 'parent_id' => 0]],
            'get_series' => $this->seriesList($line),
            'get_series_info' => $this->seriesInfo($line, (string) $request->query->get('series_id', '')),
            'get_short_epg', 'get_simple_data_table' => XuiContract::epgListings(),
            default => [],
        });
    }

    #[Route('/panel_api.php', name: 'xtream_panel_api', methods: ['GET'])]
    public function panelApi(Request $request): JsonResponse
    {
        $line = $this->line($request);
        if ($line === null) {
            return new JsonResponse(['user_info' => ['auth' => 0, 'status' => 'Invalid credentials']]);
        }

        return new JsonResponse(XuiContract::panelApi(
            $this->lineData($request, $line),
            $this->serverData($request),
            [['id' => 1, 'name' => 'Live', 'parent_id' => 0]],
        ));
    }

    #[Route('/get.php', name: 'xtream_get', methods: ['GET'])]
    public function playlist(Request $request): Response
    {
        $line = $this->line($request);
        if ($line === null) {
            return new Response('Not found', 404);
        }

        $token = $line->accessToken();
        $base = rtrim($request->getSchemeAndHttpHost(), '/');
        $lines = [
            '#EXTM3U',
            '#EXT-X-SESSION-DATA:DATA-ID="com.xui.1_5_13"',
        ];

        foreach ($this->streams($line, 'live') as $stream) {
            $name = $this->escape($stream->name());
            $lines[] = sprintf(
                '#EXTINF:-1 xui-id="%d" tvg-id="" tvg-name="%s" tvg-logo="" group-title="Live",%s',
                $stream->xtreamId(),
                $name,
                $name,
            );
            $lines[] = $base . sprintf('/live/%s/%s.ts', $token, $stream->xtreamId());
        }

        foreach ($this->streams($line, 'movie') as $stream) {
            $name = $this->escape($stream->name());
            $extension = pathinfo((string) parse_url($stream->sourceUrl(), PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'mp4';
            $lines[] = sprintf(
                '#EXTINF:-1 xui-id="%d" tvg-name="%s" tvg-logo="" group-title="VOD",%s',
                $stream->xtreamId(),
                $name,
                $name,
            );
            $lines[] = $base . sprintf('/movie/%s/%s.%s', $token, $stream->xtreamId(), $extension);
        }

        foreach ($this->streams($line, 'series') as $stream) {
            $name = $this->escape($stream->name());
            $lines[] = sprintf(
                '#EXTINF:-1 xui-id="%d" tvg-name="%s" tvg-logo="" group-title="Series",%s',
                $stream->xtreamId(),
                $name,
                $name,
            );
            $lines[] = $base . sprintf('/series/%s/%s', $token, $stream->xtreamId());
        }

        return new Response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'application/octet-stream']);
    }

    #[Route('/xmltv.php', name: 'xtream_xmltv', methods: ['GET'])]
    public function xmltv(Request $request): Response
    {
        $line = $this->line($request);
        if ($line === null) {
            return new Response('Not found', 404);
        }

        $channels = $this->em->getRepository(\App\Entity\EpgChannel::class)->findBy(
            ['tenant' => $line->tenant()],
            ['name' => 'ASC']
        );

        $from = new \DateTimeImmutable('-2 hours');
        $programmes = array_filter(
            $this->em->getRepository(\App\Entity\EpgProgramme::class)->findBy(
                ['tenant' => $line->tenant()],
                ['startAt' => 'ASC'],
                5000
            ),
            static fn (\App\Entity\EpgProgramme $programme): bool => $programme->endAt() >= $from
        );

        $xml = XuiContract::xmltv(
            array_map(static fn (\App\Entity\EpgChannel $channel): array => [
                'id' => $channel->epgId(),
                'name' => $channel->name(),
                'icon' => $channel->icon(),
            ], $channels),
            array_map(static fn (\App\Entity\EpgProgramme $programme): array => [
                'channel' => $programme->channel()->epgId(),
                'start' => $programme->startAt()->format('YmdHis O'),
                'stop' => $programme->endAt()->format('YmdHis O'),
                'title' => $programme->title(),
                'desc' => (string) ($programme->description() ?? ''),
            ], $programmes),
        );

        return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    #[Route('/live/{token}/{file}', name: 'xtream_live', methods: ['GET'])]
    public function live(string $token, string $file): Response
    {
        $line = $this->em->getRepository(Line::class)->findOneBy(['accessToken' => $token]);
        if (!$line instanceof Line) {
            return new Response('Not found', 404);
        }

        $stream = $this->streamFromFile($line, $file, 'live');
        if ($stream === null) {
            return new Response('Not found', 404);
        }

        $grant = $this->grants->issue($stream, $line);

        return new RedirectResponse($grant['url'], 302);
    }

    #[Route('/series/{token}/{file}', name: 'xtream_series_play', methods: ['GET'])]
    public function seriesEpisode(string $token, string $file): Response
    {
        $line = $this->lineByToken($token);
        if ($line === null) {
            return new Response('Not found', 404);
        }

        $episode = $this->episodeFromFile($line, $file);
        if ($episode === null) {
            return new Response('Not found', 404);
        }

        $grant = $this->grants->issueSource($episode->stream(), $line, $episode->sourceUrl());

        return new RedirectResponse($grant['url'], 302);
    }

    #[Route('/movie/{token}/{file}', name: 'xtream_movie', methods: ['GET'])]
    public function movie(string $token, string $file): Response
    {
        $line = $this->lineByToken($token);
        if ($line === null) {
            return new Response('Not found', 404);
        }

        $stream = $this->streamFromFile($line, $file, 'movie');
        if ($stream === null) {
            return new Response('Not found', 404);
        }

        $grant = $this->grants->issue($stream, $line);

        return new RedirectResponse($grant['url'], 302);
    }

    #[Route('/timeshift/{username}/{password}/{duration}/{start}/{file}', name: 'xtream_timeshift', methods: ['GET'])]
    public function timeshift(string $username, string $password, string $duration, string $start, string $file): Response
    {
        $line = $this->lineByCredentials($username, $password);
        if ($line === null) {
            return new Response('Not found', 404);
        }
        $stream = $this->streamFromFile($line, $file, 'live');
        if ($stream === null || !$stream->timeshiftEnabled()) {
            return new Response('Not found', 404);
        }
        if (!is_file($this->timeshiftDir . '/' . $stream->id()->toRfc4122() . '/index.m3u8')) {
            return new Response('Timeshift archive not ready', 404);
        }
        $token = $this->timeshiftTokens->issue($stream);
        $query = http_build_query(['start' => max(0, (int) $start), 'duration' => max(0, (int) $duration)]);
        // duration/start are passed to the archive slicer; the window is still
        // bounded by the stream's timeshift_hours setting.
        return new RedirectResponse('/api/v1/timeshift/' . $token . '/index.m3u8?' . $query, 302);
    }

    #[Route('/live/{username}/{password}/{file}', name: 'xtream_live_legacy', methods: ['GET'])]
    public function liveLegacy(string $username, string $password, string $file): Response
    {
        $line = $this->lineByCredentials($username, $password);
        if ($line === null) {
            return new Response('Not found', 404);
        }

        $stream = $this->streamFromFile($line, $file, 'live');
        if ($stream === null) {
            return new Response('Not found', 404);
        }

        return new RedirectResponse($this->grants->issue($stream, $line)['url'], 302);
    }

    #[Route('/movie/{username}/{password}/{file}', name: 'xtream_movie_legacy', methods: ['GET'])]
    public function movieLegacy(string $username, string $password, string $file): Response
    {
        $line = $this->lineByCredentials($username, $password);
        if ($line === null) {
            return new Response('Not found', 404);
        }

        $stream = $this->streamFromFile($line, $file, 'movie');
        if ($stream === null) {
            return new Response('Not found', 404);
        }

        return new RedirectResponse($this->grants->issue($stream, $line)['url'], 302);
    }

    #[Route('/series/{username}/{password}/{file}', name: 'xtream_series_legacy', methods: ['GET'])]
    public function seriesLegacy(string $username, string $password, string $file): Response
    {
        $line = $this->lineByCredentials($username, $password);
        if ($line === null) {
            return new Response('Not found', 404);
        }

        $episode = $this->episodeFromFile($line, $file);
        if ($episode === null) {
            return new Response('Not found', 404);
        }

        return new RedirectResponse($this->grants->issueSource($episode->stream(), $line, $episode->sourceUrl())['url'], 302);
    }

    private function lineByToken(string $token): ?Line
    {
        if ($token === '') {
            return null;
        }

        $line = $this->em->getRepository(Line::class)->findOneBy(['accessToken' => $token]);

        return $line instanceof Line ? $line : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function loginPayload(Request $request, Line $line): array
    {
        return XuiContract::login($this->lineData($request, $line), $this->serverData($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function lineData(Request $request, Line $line): array
    {
        return [
            'username' => $line->username(),
            'password' => (string) $request->query->get('password', ''),
            'exp_date' => (string) ($line->expiresAt()?->getTimestamp() ?? 0),
            'created_at' => (string) $line->createdAt()->getTimestamp(),
            'max_connections' => $line->maxConnections(),
            'formats' => ['m3u8', 'ts', 'rtmp'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serverData(Request $request): array
    {
        return [
            'url' => $request->getHost(),
            'port' => $request->getPort(),
            'https_port' => 443,
            'protocol' => $request->getScheme(),
            'rtmp_port' => 8880,
            'timezone' => date_default_timezone_get(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function liveStreams(Line $line): array
    {
        return XuiContract::liveStreams(array_map(fn (Stream $stream): array => [
            'id' => $stream->xtreamId(),
            'name' => $stream->name(),
            'icon' => '',
            'category_id' => 1,
            'category_ids' => [1],
            'added' => $this->addedTimestamp($stream),
            'epg_channel_id' => null,
            'tv_archive' => 0,
            'tv_archive_duration' => 0,
            'direct_source' => '',
        ], $this->streams($line, 'live')));
    }

    private function addedTimestamp(Stream $stream): int
    {
        return method_exists($stream, 'createdAt') ? $stream->createdAt()->getTimestamp() : time();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function vodStreams(Line $line): array
    {
        return XuiContract::vodStreams(array_map(fn (Stream $stream): array => [
            'id' => $stream->xtreamId(),
            'name' => $stream->name(),
            'year' => $stream->year(),
            'icon' => '',
            'added' => $this->addedTimestamp($stream),
            'plot' => (string) ($stream->description() ?? ''),
            'category_id' => 1,
            'category_ids' => [1],
            'container_extension' => 'mp4',
            'direct_source' => '',
        ], $this->streams($line, 'movie')));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function seriesList(Line $line): array
    {
        return array_map(fn (Stream $stream): array => [
            'num' => 1,
            'name' => $stream->name(),
            'series_id' => $stream->xtreamId(),
            'cover' => (string) ($stream->coverUrl() ?? ''),
            'plot' => (string) ($stream->description() ?? ''),
            'cast' => '',
            'director' => '',
            'genre' => '',
            'releaseDate' => '',
            'last_modified' => '',
            'rating' => '0',
            'rating_5based' => 0.0,
            'backdrop_path' => [],
            'category_id' => '1',
        ], $this->streams($line, 'series'));
    }

    /**
     * @return array<string, mixed>
     */
    private function seriesInfo(Line $line, string $seriesId): array
    {
        $stream = $this->resolveStream($line->tenant(), $seriesId, 'series');

        if (!$stream instanceof Stream) {
            return [];
        }

        $episodes = $this->em->getRepository(\App\Entity\Episode::class)->findBy(
            ['stream' => $stream],
            ['seasonNum' => 'ASC', 'episodeNum' => 'ASC']
        );

        $grouped = [];
        foreach ($episodes as $episode) {
            $grouped[(string) $episode->seasonNum()][] = [
                'id' => $episode->id()->toRfc4122(),
                'episode_num' => $episode->episodeNum(),
                'title' => $episode->title(),
                'container_extension' => 'mp4',
                'info' => ['plot' => (string) ($stream->description() ?? ''), 'duration' => ''],
            ];
        }

        return [
            'seasons' => array_map(static fn (int|string $season): array => [
                'season_number' => (int) $season,
                'name' => 'Season ' . $season,
            ], array_keys($grouped)),
            'info' => [
                'name' => $stream->name(),
                'cover' => (string) ($stream->coverUrl() ?? ''),
                'plot' => (string) ($stream->description() ?? ''),
                'cast' => '',
                'director' => '',
                'genre' => '',
                'releaseDate' => '',
                'rating' => '0',
                'backdrop_path' => [],
            ],
            'episodes' => $grouped,
        ];
    }

    private function episodeFromFile(Line $line, string $file): ?\App\Entity\Episode
    {
        $id = strstr($file, '.', true);
        if ($id === false || $id === '') {
            return null;
        }

        try {
            $episode = $this->em->find(\App\Entity\Episode::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        if (!$episode instanceof \App\Entity\Episode || !$episode->enabled()) {
            return null;
        }

        if (!$this->isAllowed($line, $episode->stream())) {
            return null;
        }

        return $episode->tenant()->id()->equals($line->tenant()->id()) ? $episode : null;
    }

    /**
     * @return list<Stream>
     */
    private function streams(Line $line, string $kind): array
    {
        $links = $this->em->getRepository(LineBouquet::class)->findBy(['line' => $line]);

        if ($links === []) {
            return $this->em->getRepository(Stream::class)->findBy([
                'tenant' => $line->tenant(),
                'kind' => $kind,
                'enabled' => true,
            ], ['createdAt' => 'DESC']);
        }

        $streams = [];
        foreach ($links as $link) {
            $items = $this->em->getRepository(BouquetItem::class)->findBy(['bouquet' => $link->bouquet()]);
            foreach ($items as $item) {
                $stream = $item->stream();
                if ($stream->kind() === $kind && $stream->enabled()) {
                    $streams[$stream->id()->toRfc4122()] = $stream;
                }
            }
        }

        return array_values($streams);
    }

    private function isAllowed(Line $line, Stream $stream): bool
    {
        $links = $this->em->getRepository(LineBouquet::class)->findBy(['line' => $line]);
        if ($links === []) {
            return true;
        }

        foreach ($links as $link) {
            if ($this->em->getRepository(BouquetItem::class)->findOneBy([
                'bouquet' => $link->bouquet(),
                'stream' => $stream,
            ]) !== null) {
                return true;
            }
        }

        return false;
    }

    private function streamFromFile(Line $line, string $file, string $kind): ?Stream
    {
        $id = strstr($file, '.', true);
        if ($id === false || $id === '') {
            return null;
        }

        $stream = $this->resolveStream($line->tenant(), (string) $id, $kind);
        if (!$stream instanceof Stream || !$stream->enabled()) {
            return null;
        }

        if (!$this->isAllowed($line, $stream)) {
            return null;
        }

        return $stream;
    }

    private function resolveStream(\App\Entity\Tenant $tenant, string $id, string $kind): ?Stream
    {
        if (ctype_digit($id)) {
            $stream = $this->em->getRepository(Stream::class)->findOneBy([
                'tenant' => $tenant,
                'xtreamId' => (int) $id,
            ]);
        } else {
            try {
                $stream = $this->em->find(Stream::class, \Symfony\Component\Uid\Uuid::fromString($id));
            } catch (\InvalidArgumentException) {
                return null;
            }
        }

        return $stream instanceof Stream && $stream->tenant()->id()->equals($tenant->id()) && $stream->kind() === $kind
            ? $stream
            : null;
    }

    private function line(Request $request): ?Line
    {
        return $this->lineByCredentials(
            (string) $request->query->get('username', ''),
            (string) $request->query->get('password', '')
        );
    }

    private function lineByCredentials(string $username, string $password): ?Line
    {
        if ($username === '' || $password === '') {
            return null;
        }

        $line = $this->em->getRepository(Line::class)->findOneBy(['username' => $username]);
        if (!$line instanceof Line || $line->status() !== 'active') {
            return null;
        }

        return password_verify($password, $line->secretHash()) ? $line : null;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function xml(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }
}
