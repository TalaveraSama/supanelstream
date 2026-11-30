<?php

declare(strict_types=1);

namespace App\Library;

use App\Entity\Episode;
use App\Entity\Stream;
use App\Entity\Tenant;
use App\Settings\SettingsService;
use App\Settings\TmdbClient;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Scans configured media folders and catalogs movies/series.
 *
 * Supported files:
 *  - .strm containing an http(s) URL
 *  - video/HLS files served through the configured media_base_url
 *
 * Series are detected from SxxExx or NxNN naming and grouped into a series
 * stream with episodes.
 */
final class LibraryScanner
{
    private const VIDEO_EXTENSIONS = ['strm', 'mp4', 'mkv', 'avi', 'mov', 'ts', 'm3u8'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SettingsService $settings,
        private readonly TmdbClient $tmdb,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function scan(Tenant $tenant, ?string $requestedPath, bool $dryRun, bool $enrich): array
    {
        $roots = $this->settings->roots($tenant);

        $targets = [];
        if ($requestedPath !== null && trim($requestedPath) !== '') {
            $real = realpath($requestedPath);
            if ($real === false || !is_dir($real)) {
                return ['error' => 'Path does not exist or is not a directory.'];
            }
            if ($roots !== [] && !$this->insideAnyRoot($real, $roots)) {
                return ['error' => 'Path is not inside a configured library root.'];
            }
            $targets[] = $real;
        } else {
            if ($roots === []) {
                return ['error' => 'Configure at least one library root in Settings first.'];
            }
            foreach ($roots as $root) {
                $real = realpath($root);
                if ($real !== false && is_dir($real)) {
                    $targets[] = $real;
                }
            }
        }
        if ($targets === []) {
            return ['error' => 'None of the configured library roots exist.'];
        }

        $mediaBase = rtrim((string) $this->settings->get($tenant, 'media_base_url', ''), '/');
        $extensions = array_values(array_filter(array_map('trim', explode(',', (string) $this->settings->get(
            $tenant,
            'scanner_extensions',
            implode(',', self::VIDEO_EXTENSIONS)
        )))));
        $extensions = $extensions !== [] ? array_map('strtolower', $extensions) : self::VIDEO_EXTENSIONS;

        $result = [
            'scanned' => 0,
            'movies' => 0,
            'series' => 0,
            'episodes' => 0,
            'skipped' => 0,
            'errors' => [],
            'samples' => [],
            'dry_run' => $dryRun,
        ];
        $seriesCache = [];

        foreach ($targets as $target) {
            try {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($target, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::LEAVES_ONLY
                );
            } catch (\Throwable $exception) {
                $result['errors'][] = $exception->getMessage();
                continue;
            }

            foreach ($iterator as $file) {
                if ($result['scanned'] >= 5000) {
                    break 2;
                }
                if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                    continue;
                }
                $extension = strtolower($file->getExtension());
                if (!in_array($extension, $extensions, true)) {
                    continue;
                }
                $result['scanned']++;
                $path = $file->getPathname();
                $root = $this->rootFor($path, $targets);
                if ($root === null) {
                    $result['skipped']++;
                    continue;
                }
                $relative = ltrim(str_replace('\\', '/', substr($path, strlen($root))), '/');

                $source = $this->source($file, $relative, $extension, $mediaBase);
                if ($source === null) {
                    $result['skipped']++;
                    $result['errors'][] = 'No media_base_url for local file: ' . $relative;
                    continue;
                }

                $name = $this->titleFromFilename($file->getFilename());
                if (preg_match('/S(\d{1,2})[ ._-]?E(\d{1,3})/i', $name, $matches)) {
                    $season = (int) $matches[1];
                    $episodeNo = (int) $matches[2];
                    $seriesTitle = trim(preg_replace('/S\d{1,2}[ ._-]?E\d{1,3}.*$/i', '', $name) ?? $name) ?: $name;
                    $seriesTitle = $this->cleanTitle($seriesTitle);
                    $series = $seriesCache[$seriesTitle] ?? $this->em->getRepository(Stream::class)->findOneBy([
                        'tenant' => $tenant,
                        'name' => $seriesTitle,
                        'kind' => 'series',
                    ]);
                    if ($series === null) {
                        try {
                            $series = new Stream($tenant, $seriesTitle, 'series', $source);
                        } catch (\InvalidArgumentException) {
                            $result['skipped']++;
                            continue;
                        }
                        if ($enrich) {
                            $this->enrichSeries($tenant, $series, $seriesTitle);
                        }
                        if (!$dryRun) {
                            $this->em->persist($series);
                        }
                        $seriesCache[$seriesTitle] = $series;
                        $result['series']++;
                    }

                    $existing = $this->em->getRepository(Episode::class)->findOneBy([
                        'stream' => $series,
                        'seasonNum' => $season,
                        'episodeNum' => $episodeNo,
                    ]);
                    if ($existing !== null) {
                        $result['skipped']++;
                        continue;
                    }
                    $episode = new Episode($tenant, $series, $season, $episodeNo, sprintf('S%02dE%02d', $season, $episodeNo), $source);
                    if (!$dryRun) {
                        $this->em->persist($episode);
                    }
                    $result['episodes']++;
                    if (count($result['samples']) < 20) {
                        $result['samples'][] = ['type' => 'episode', 'name' => $seriesTitle . ' ' . $episode->title(), 'source' => $source];
                    }
                    continue;
                }

                $title = $this->cleanTitle($name);
                $year = null;
                if (preg_match('/\b(19|20)\d{2}\b/', $name, $yearMatch)) {
                    $year = (int) $yearMatch[0];
                }
                $existing = $this->em->getRepository(Stream::class)->findOneBy([
                    'tenant' => $tenant,
                    'name' => $title,
                    'kind' => 'movie',
                ]);
                if ($existing !== null) {
                    $result['skipped']++;
                    continue;
                }
                try {
                    $movie = new Stream($tenant, $title, 'movie', $source);
                } catch (\InvalidArgumentException) {
                    $result['skipped']++;
                    continue;
                }
                if ($enrich) {
                    $this->enrichMovie($tenant, $movie, $title, $year);
                } elseif ($year !== null) {
                    $movie->setMetadata(null, null, $year, null);
                }
                if (!$dryRun) {
                    $this->em->persist($movie);
                }
                $result['movies']++;
                if (count($result['samples']) < 20) {
                    $result['samples'][] = ['type' => 'movie', 'name' => $title, 'source' => $source];
                }
            }
        }

        if (!$dryRun) {
            $this->em->flush();
        }

        return $result;
    }

    /**
     * @param list<string> $roots
     */
    private function insideAnyRoot(string $path, array $roots): bool
    {
        foreach ($roots as $root) {
            $real = realpath($root);
            if ($real !== false && $this->inside($path, $real)) {
                return true;
            }
        }

        return false;
    }

    private function inside(string $path, string $root): bool
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');
        $root = rtrim(str_replace('\\', '/', $root), '/');

        return $path === $root || str_starts_with($path, $root . '/');
    }

    private function rootFor(string $path, array $targets): ?string
    {
        foreach ($targets as $target) {
            if ($this->inside($path, $target)) {
                return rtrim(str_replace('\\', '/', $target), '/');
            }
        }

        return null;
    }

    private function source(\SplFileInfo $file, string $relative, string $extension, string $mediaBase): ?string
    {
        if ($extension === 'strm') {
            $raw = trim((string) file_get_contents($file->getPathname(), false, null, 0, 4096));

            return Stream::isSupportedSource($raw) ? $raw : null;
        }
        if ($mediaBase === '') {
            return null;
        }

        $encoded = implode('/', array_map('rawurlencode', explode('/', $relative)));

        return $mediaBase . '/' . $encoded;
    }

    private function titleFromFilename(string $filename): string
    {
        return (string) pathinfo($filename, PATHINFO_FILENAME);
    }

    private function cleanTitle(string $value): string
    {
        $value = preg_replace('/\[[^\]]*\]|\([^)]*\)/u', ' ', $value) ?? $value;
        $value = preg_replace('/[._]+/', ' ', $value) ?? $value;
        $value = preg_replace('/\b(1080p|720p|2160p|4k|bluray|brrip|webrip|web-dl|hdtv|x264|x265|hevc|aac|dts)\b/i', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return trim($value, " -_.");
    }

    private function enrichMovie(Tenant $tenant, Stream $stream, string $title, ?int $year): void
    {
        $match = $this->tmdb->best($tenant, $title, 'movie', $year);
        if ($match === null) {
            return;
        }
        $stream->setMetadata(
            $match['overview'] !== '' ? $match['overview'] : null,
            $match['poster'] !== '' ? $match['poster'] : null,
            $match['year'] ?? $year,
            null
        );
    }

    private function enrichSeries(Tenant $tenant, Stream $stream, string $title): void
    {
        $match = $this->tmdb->best($tenant, $title, 'tv');
        if ($match === null) {
            return;
        }
        $stream->setMetadata(
            $match['overview'] !== '' ? $match['overview'] : null,
            $match['poster'] !== '' ? $match['poster'] : null,
            $match['year'] ?? null,
            null
        );
    }
}
