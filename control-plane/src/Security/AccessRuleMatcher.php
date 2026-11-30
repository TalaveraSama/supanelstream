<?php

declare(strict_types=1);

namespace App\Security;

/**
 * IP/CIDR and user-agent rules used by line grants.
 *
 * Empty rule sets allow everything. CIDR matching uses inet_pton so IPv4 and
 * IPv6 are compared bit by bit without string tricks.
 */
final class AccessRuleMatcher
{
    /**
     * @param list<string> $rules
     */
    public static function ipAllowed(string $ip, array $rules): bool
    {
        if ($rules === []) {
            return true;
        }

        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        foreach ($rules as $rule) {
            if (self::matchesCidr($packed, $rule)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $rules
     */
    public static function userAgentAllowed(string $userAgent, array $rules): bool
    {
        if ($rules === []) {
            return true;
        }
        if ($userAgent === '') {
            return false;
        }

        foreach ($rules as $rule) {
            $pattern = $rule;
            if ($pattern !== '' && $pattern[0] !== '/' && !str_starts_with($pattern, '#')) {
                $pattern = '#' . str_replace('#', '\\#', $pattern) . '#i';
            }
            if (@preg_match($pattern, $userAgent) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int,string>|string|null $rules
     *
     * @return list<string>
     */
    public static function normalize(array|string|null $rules): array
    {
        if ($rules === null) {
            return [];
        }
        $list = is_array($rules) ? $rules : preg_split('/[\r\n,]+/', $rules);
        if (!is_array($list)) {
            return [];
        }

        return array_values(array_filter(array_map('trim', $list), static fn (string $rule): bool => $rule !== ''));
    }

    private static function matchesCidr(string $packedIp, string $rule): bool
    {
        $rule = trim($rule);
        if ($rule === '') {
            return false;
        }

        if (!str_contains($rule, '/')) {
            $exact = @inet_pton($rule);

            return $exact !== false && hash_equals($packedIp, $exact);
        }

        [$network, $prefix] = explode('/', $rule, 2);
        if (!ctype_digit($prefix)) {
            return false;
        }
        $packedNetwork = @inet_pton($network);
        if ($packedNetwork === false || strlen($packedNetwork) !== strlen($packedIp)) {
            return false;
        }

        $bits = (int) $prefix;
        $max = strlen($packedIp) * 8;
        if ($bits < 0 || $bits > $max) {
            return false;
        }

        $bytes = intdiv($bits, 8);
        $remainder = $bits % 8;
        if ($bytes > 0 && !hash_equals(substr($packedIp, 0, $bytes), substr($packedNetwork, 0, $bytes))) {
            return false;
        }
        if ($remainder === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($packedIp[$bytes]) & $mask) === (ord($packedNetwork[$bytes]) & $mask);
    }
}
