<?php

declare(strict_types=1);

namespace App\Security;

use Doctrine\DBAL\Connection;

/**
 * IPv4-only resolver backed by the local geoip_ranges table. The free DB-IP
 * Lite databases are imported by app:geoip:import; no external lookup happens
 * on the grant path.
 */
final class GeoIpResolver
{
    /** @var array<string,array{country:?string,asn:?string,isp:?string}> */
    private array $cache = [];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{country:?string,asn:?string,isp:?string}
     */
    public function resolve(?string $ip): array
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return ['country' => null, 'asn' => null, 'isp' => null];
        }
        if (isset($this->cache[$ip])) {
            return $this->cache[$ip];
        }

        $numeric = sprintf('%u', ip2long($ip));
        $rows = $this->connection->fetchAllAssociative(
            'SELECT kind, value, label FROM geoip_ranges WHERE start_ip <= ? AND end_ip >= ?',
            [(int) $numeric, (int) $numeric]
        );
        $result = ['country' => null, 'asn' => null, 'isp' => null];
        foreach ($rows as $row) {
            if ($row['kind'] === 'country') {
                $result['country'] = strtoupper((string) $row['value']);
            } elseif ($row['kind'] === 'asn') {
                $result['asn'] = (string) $row['value'];
                $result['isp'] = $row['label'] !== null && $row['label'] !== '' ? (string) $row['label'] : null;
            }
        }

        return $this->cache[$ip] = $result;
    }
}
