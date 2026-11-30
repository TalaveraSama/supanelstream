<?php

declare(strict_types=1);

namespace App\Streaming;

use App\Service\SourceUrlPolicy;

final class HttpSourceProbe implements SourceProbe
{
    public function __construct(private readonly ?SourceUrlPolicy $policy = null, private readonly int $timeoutSeconds = 5)
    {
    }

    public function isAvailable(string $url): bool
    {
        if (preg_match('#^https?://#i', $url) !== 1) {
            return false;
        }
        if ($this->policy !== null && !$this->policy->isAllowed($url)) {
            return false;
        }

        if (function_exists('curl_init')) {
            $handle = curl_init($url);
            if ($handle === false) {
                return false;
            }

            curl_setopt_array($handle, [
                CURLOPT_NOBODY => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeoutSeconds,
                CURLOPT_CONNECTTIMEOUT => $this->timeoutSeconds,
            ]);
            $result = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            curl_close($handle);

            if ($result !== false && $status >= 200 && $status < 400) {
                return true;
            }

            // Some origins reject HEAD; retry with a tiny ranged GET.
            $handle = curl_init($url);
            if ($handle === false) {
                return false;
            }
            curl_setopt_array($handle, [
                CURLOPT_RANGE => '0-0',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeoutSeconds,
                CURLOPT_CONNECTTIMEOUT => $this->timeoutSeconds,
            ]);
            $result = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            curl_close($handle);

            return $result !== false && $status >= 200 && $status < 400;
        }

        $context = stream_context_create([
            'http' => ['method' => 'HEAD', 'timeout' => $this->timeoutSeconds, 'ignore_errors' => true],
        ]);
        $headers = @get_headers($url, true, $context);

        return is_array($headers) && isset($headers[0]) && str_contains((string) $headers[0], '200');
    }
}
