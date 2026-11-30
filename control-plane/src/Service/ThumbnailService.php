<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Stream;

final class ThumbnailService
{
    public function __construct(private readonly string $thumbnailsDir)
    {
    }

    /**
     * @return array{path:string,size:int}
     */
    public function generate(Stream $stream): array
    {
        if (!is_dir($this->thumbnailsDir) && !mkdir($this->thumbnailsDir, 0770, true) && !is_dir($this->thumbnailsDir)) {
            throw new \RuntimeException('Cannot create thumbnail directory.');
        }

        $path = $this->pathFor($stream);
        $command = '/usr/bin/ffmpeg -hide_banner -loglevel error -y'
            . ' -ss 2 -i ' . escapeshellarg($stream->sourceUrl())
            . ' -frames:v 1 -vf ' . escapeshellarg('scale=320:-2')
            . ' ' . escapeshellarg($path) . ' 2>&1';
        $output = [];
        $code = 0;
        exec($command, $output, $code);
        if ($code !== 0 || !is_file($path) || filesize($path) === 0) {
            @unlink($path);
            throw new \RuntimeException('ffmpeg failed: ' . implode(' ', array_slice($output, 0, 3)));
        }

        return ['path' => $path, 'size' => (int) filesize($path)];
    }

    public function pathFor(Stream $stream): string
    {
        return $this->thumbnailsDir . '/stream-' . $stream->id()->toRfc4122() . '.jpg';
    }

    public function existing(Stream $stream): ?string
    {
        $path = $this->pathFor($stream);
        if (is_file($path) && filesize($path) > 0) {
            chmod($path, 0640);

            return $path;
        }

        return null;
    }
}
