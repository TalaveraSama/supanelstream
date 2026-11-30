<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Server;

/**
 * Connectivity probe behind the XUI One style "install server" flow: before a
 * load balancer receives stream assignments, the main server verifies that the
 * node's SSH and streaming ports are reachable. The main server itself needs
 * no installation (it hosts the panel).
 */
final class ServerProbeService
{
    /**
     * @return array{ok: bool, detail: string}
     */
    public function probe(Server $server): array
    {
        if ($server->role() === 'main') {
            return [
                'ok' => true,
                'detail' => 'Main server: this is the panel host itself, nothing to install.',
            ];
        }

        $sshOk = $this->tcp($server->host(), $server->sshPort());
        $streamOk = $this->tcp($server->host(), $server->port());

        $parts = [
            sprintf('ssh %s:%d %s', $server->host(), $server->sshPort(), $sshOk ? 'reachable' : 'unreachable'),
            sprintf('stream %s:%d %s', $server->host(), $server->port(), $streamOk ? 'reachable' : 'unreachable'),
        ];
        if ($sshOk && $streamOk) {
            $parts[] = 'If the node is new, run deploy/install.sh on it (bundle from the releases page).';
        }

        return [
            'ok' => $sshOk && $streamOk,
            'detail' => implode('; ', $parts),
        ];
    }

    private function tcp(string $host, int $port): bool
    {
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($host, $port, $errno, $errstr, 3.0);
        if (is_resource($socket)) {
            fclose($socket);

            return true;
        }

        return false;
    }
}
