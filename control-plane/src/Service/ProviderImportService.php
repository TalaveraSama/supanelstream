<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Category;
use App\Entity\Provider;
use App\Entity\Stream;
use Doctrine\ORM\EntityManagerInterface;

final class ProviderImportService
{
    private const MAX_BYTES = 10 * 1024 * 1024;
    private const MAX_ENTRIES = 5000;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @return array{imported:int,skipped:int,error:?string}
     */
    public function import(Provider $provider): array
    {
        if ($provider->kind() !== 'm3u') {
            return ['imported' => 0, 'skipped' => 0, 'error' => 'Only M3U providers can be imported.'];
        }
        $context = stream_context_create([
            'http' => ['timeout' => 15, 'follow_location' => 1, 'max_redirects' => 3, 'user_agent' => 'ForkPanelCore/1.0'],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $handle = @fopen($provider->url(), 'rb', false, $context);
        if ($handle === false) {
            return ['imported' => 0, 'skipped' => 0, 'error' => 'Cannot open provider URL.'];
        }
        $body = (string) stream_get_contents($handle, self::MAX_BYTES);
        fclose($handle);
        if (!str_starts_with(ltrim($body), '#EXTM3U')) {
            return ['imported' => 0, 'skipped' => 0, 'error' => 'Response is not an M3U playlist.'];
        }
        if (str_contains($body, '#EXT-X-TARGETDURATION')) {
            return ['imported' => 0, 'skipped' => 0, 'error' => 'HLS media playlists cannot be imported as channels.'];
        }

        $existingSources = [];
        foreach ($this->em->createQuery('SELECT s.sourceUrl FROM App\\Entity\\Stream s WHERE s.tenant = :tenant')
                     ->setParameter('tenant', $provider->tenant())->getSingleColumnResult() as $url) {
            $existingSources[(string) $url] = true;
        }
        $categories = [];
        foreach ($this->em->getRepository(Category::class)->findBy(['tenant' => $provider->tenant(), 'kind' => 'live']) as $category) {
            $categories[$category->name()] = $category;
        }

        $imported = 0;
        $skipped = 0;
        $currentName = null;
        $currentGroup = '';
        $position = 0;
        foreach (preg_split('/\r?\n/', $body) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, '#EXTINF:')) {
                $comma = strrpos($line, ',');
                $currentName = $comma !== false ? trim(substr($line, $comma + 1)) : 'Channel';
                if ($currentName === '') {
                    $currentName = 'Channel';
                }
                if (preg_match('/group-title="([^"]*)"/i', $line, $match) === 1) {
                    $currentGroup = trim($match[1]);
                }
                continue;
            }
            if (str_starts_with($line, '#')) {
                continue;
            }
            if (!Stream::isSupportedSource($line)) {
                $skipped++;
                continue;
            }
            if ($currentName === null || isset($existingSources[$line])) {
                $skipped++;
                $currentName = null;
                continue;
            }
            if ($imported >= self::MAX_ENTRIES) {
                break;
            }
            try {
                $stream = new Stream($provider->tenant(), $currentName, 'live', $line);
            } catch (\InvalidArgumentException) {
                $skipped++;
                $currentName = null;
                continue;
            }
            if ($currentGroup !== '') {
                $category = $categories[$currentGroup] ?? null;
                if ($category === null) {
                    $category = new Category($provider->tenant(), $currentGroup, 'live', count($categories));
                    $this->em->persist($category);
                    $categories[$currentGroup] = $category;
                }
                $stream->setCategory($category);
            }
            $stream->setPosition($position++);
            $this->em->persist($stream);
            $existingSources[$line] = true;
            $imported++;
            $currentName = null;
        }
        $this->em->flush();

        return ['imported' => $imported, 'skipped' => $skipped, 'error' => null];
    }
}
