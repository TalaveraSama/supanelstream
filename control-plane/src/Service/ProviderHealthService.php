<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Provider;

final class ProviderHealthService
{
    public function check(Provider $provider): void
    {
        $context = stream_context_create([
            'http' => ['timeout' => 6, 'follow_location' => 1, 'max_redirects' => 3, 'user_agent' => 'ForkPanelCore/1.0'],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $handle = @fopen($provider->url(), 'rb', false, $context);
        if ($handle === false) {
            $provider->markCheck('error', 'Could not open provider URL.');

            return;
        }
        $head = (string) fread($handle, 8192);
        fclose($handle);

        if ($provider->kind() === 'm3u' && !str_contains(strtoupper($head), '#EXTM3U')) {
            $provider->markCheck('error', 'Response is not an M3U playlist.');

            return;
        }
        $provider->markCheck('ok');
    }
}
