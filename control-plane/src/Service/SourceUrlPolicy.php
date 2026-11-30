<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Origin URL policy for tenant-supplied source URLs (SSRF hardening).
 *
 * http(s) origins must not target loopback, private, link-local or otherwise
 * reserved addresses unless STREAM_SOURCE_ALLOW_PRIVATE=1 (single-operator
 * installs whose encoders live on the LAN). Hostnames are resolved and every
 * resolved address is checked; a host that does not resolve is allowed
 * because it cannot be reached anyway (fail closed only on real targets).
 *
 * Non-http schemes (s3://) are out of scope: they are not HTTP fetches.
 */
final class SourceUrlPolicy
{
    public function __construct(private readonly string $allowPrivate = '')
    {
    }

    public function allowPrivate(): bool
    {
        return in_array(strtolower(trim($this->allowPrivate)), ['1', 'true', 'yes'], true);
    }

    public function isAllowed(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        $scheme = strtolower((string) $parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            // s3:// and friends are not fetched over HTTP by the panel.
            return true;
        }

        if ($this->allowPrivate()) {
            return true;
        }

        $host = strtolower(trim((string) $parts['host'], '[]'));
        if ($host === '') {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->isPublicIp($host);
        }

        $ips = [];
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            $ips = $v4;
        }
        foreach (@dns_get_record($host, \DNS_AAAA) ?: [] as $record) {
            if (isset($record['ipv6'])) {
                $ips[] = (string) $record['ipv6'];
            }
        }

        foreach ($ips as $ip) {
            if (!$this->isPublicIp($ip)) {
                return false;
            }
        }

        // No records: the host is unreachable, nothing to fetch.
        return true;
    }

    public function assertAllowed(string $url): void
    {
        if (!$this->isAllowed($url)) {
            throw new \InvalidArgumentException('source_url points at a private or reserved address.');
        }
    }

    private function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            \FILTER_VALIDATE_IP,
            \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }
}
