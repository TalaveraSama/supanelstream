<?php

declare(strict_types=1);

namespace App\Settings;

use App\Entity\Tenant;

/**
 * Minimal TMDB v3 client. The API key is read from tenant settings (encrypted
 * at rest) or the TMDB_API_KEY environment fallback.
 */
final class TmdbClient
{
    public function __construct(private readonly SettingsService $settings)
    {
    }

    /**
     * @return list<array{id: int, title: string, overview: string, poster: string, year: int|null}>
     */
    public function search(Tenant $tenant, string $query, string $type = 'movie', ?int $year = null): array
    {
        $key = (string) $this->settings->get($tenant, 'tmdb_api_key', '');
        if ($key === '' || trim($query) === '') {
            return [];
        }

        $endpoint = $type === 'tv' ? 'search/tv' : 'search/movie';
        $params = [
            'api_key' => $key,
            'query' => $query,
            'language' => 'es-ES',
            'include_adult' => 'false',
        ];
        if ($year !== null && $type === 'movie') {
            $params['year'] = (string) $year;
        }

        $url = 'https://api.themoviedb.org/3/' . $endpoint . '?' . http_build_query($params);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if (!is_string($body) || $status !== 200) {
            return [];
        }

        $data = json_decode($body, true);
        if (!is_array($data) || !isset($data['results']) || !is_array($data['results'])) {
            return [];
        }

        $results = [];
        foreach (array_slice($data['results'], 0, 10) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = (string) ($item['title'] ?? $item['name'] ?? '');
            if ($title === '') {
                continue;
            }
            $poster = (string) ($item['poster_path'] ?? '');
            $date = (string) ($item['release_date'] ?? $item['first_air_date'] ?? '');
            $results[] = [
                'id' => (int) ($item['id'] ?? 0),
                'title' => $title,
                'overview' => (string) ($item['overview'] ?? ''),
                'poster' => $poster !== '' ? 'https://image.tmdb.org/t/p/w500' . $poster : '',
                'year' => preg_match('/^\d{4}/', $date) ? (int) substr($date, 0, 4) : null,
            ];
        }

        return $results;
    }

    /**
     * @return array{title: string, overview: string, poster: string, year: int|null}|null
     */
    public function best(Tenant $tenant, string $query, string $type = 'movie', ?int $year = null): ?array
    {
        $results = $this->search($tenant, $query, $type, $year);

        return $results[0] ?? null;
    }
}
