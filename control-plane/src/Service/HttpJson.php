<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Minimal JSON HTTP client built on curl (no extra composer deps).
 *
 * @phpstan-type Result array{status: int, json: mixed, raw: string, error: string|null}
 */
final class HttpJson
{
    /**
     * @param array<string, string> $headers
     * @param array{0: string, 1: string}|null $basic [user, pass]
     * @return Result
     */
    public function request(
        string $method,
        string $url,
        ?array $json = null,
        array $headers = [],
        ?array $basic = null,
        int $timeout = 15,
    ): array {
        $ch = curl_init();
        if ($ch === false) {
            return ['status' => 0, 'json' => null, 'raw' => '', 'error' => 'curl_init failed'];
        }

        $requestHeaders = ['Accept: application/json'];
        if ($json !== null) {
            $requestHeaders[] = 'Content-Type: application/json';
        }
        foreach ($headers as $name => $value) {
            $requestHeaders[] = $name . ': ' . $value;
        }

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $requestHeaders,
        ]);

        if ($json !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }
        if ($basic !== null) {
            curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            curl_setopt($ch, CURLOPT_USERPWD, $basic[0] . ':' . $basic[1]);
        }

        $raw = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($raw === false) {
            return ['status' => 0, 'json' => null, 'raw' => '', 'error' => $error !== '' ? $error : 'connection failed'];
        }

        $decoded = json_decode((string) $raw, true);

        return [
            'status' => $status,
            'json' => json_last_error() === JSON_ERROR_NONE ? $decoded : null,
            'raw' => (string) $raw,
            'error' => null,
        ];
    }

    /**
     * POST a raw (non-JSON) body, e.g. a Widevine license request.
     *
     * @param array<string, string> $headers
     * @return Result
     */
    public function postRaw(string $url, string $body, array $headers = [], int $timeout = 20): array
    {
        $ch = curl_init();
        if ($ch === false) {
            return ['status' => 0, 'json' => null, 'raw' => '', 'error' => 'curl_init failed'];
        }

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/octet-stream'], $headers),
        ]);

        $raw = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($raw === false) {
            return ['status' => 0, 'json' => null, 'raw' => '', 'error' => $error !== '' ? $error : 'connection failed'];
        }

        return ['status' => $status, 'json' => null, 'raw' => (string) $raw, 'error' => null];
    }
}
