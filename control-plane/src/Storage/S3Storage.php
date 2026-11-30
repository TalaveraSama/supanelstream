<?php

declare(strict_types=1);

namespace App\Storage;

use Aws\S3\S3Client;

/**
 * S3-compatible object storage (AWS S3, MinIO, R2, Wasabi).
 *
 * Media is never proxied through PHP: the API returns short-lived presigned
 * URLs and the data plane reads the object directly.
 */
final class S3Storage
{
    private ?S3Client $client = null;

    public function __construct(
        private readonly string $endpoint,
        private readonly string $region,
        private readonly string $bucket,
        private readonly string $accessKey,
        private readonly string $secretKey,
        private readonly bool $pathStyle,
    ) {
    }

    public function bucket(): string
    {
        return $this->bucket;
    }

    public function presignGet(string $key, int $ttl = 900): string
    {
        $command = $this->client()->getCommand('GetObject', [
            'Bucket' => $this->bucket,
            'Key' => ltrim($key, '/'),
        ]);

        return (string) $this->client()->createPresignedRequest($command, '+' . max(60, $ttl) . ' seconds')->getUri();
    }

    /**
     * @return array{url: string, headers: array<string, string>, key: string}
     */
    public function presignPut(string $key, string $contentType, int $ttl = 900): array
    {
        $key = ltrim($key, '/');
        $command = $this->client()->getCommand('PutObject', [
            'Bucket' => $this->bucket,
            'Key' => $key,
            'ContentType' => $contentType,
        ]);

        return [
            'url' => (string) $this->client()->createPresignedRequest($command, '+' . max(60, $ttl) . ' seconds')->getUri(),
            'headers' => ['Content-Type' => $contentType],
            'key' => $key,
        ];
    }

    private function client(): S3Client
    {
        if ($this->client === null) {
            $this->client = new S3Client([
                'version' => 'latest',
                'region' => $this->region ?: 'us-east-1',
                'endpoint' => $this->endpoint ?: null,
                'use_path_style_endpoint' => $this->pathStyle,
                'credentials' => [
                    'key' => $this->accessKey,
                    'secret' => $this->secretKey,
                ],
            ]);
        }

        return $this->client;
    }
}
