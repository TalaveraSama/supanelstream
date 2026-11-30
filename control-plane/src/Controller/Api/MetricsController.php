<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class MetricsController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ?string $metricsToken = null,
    ) {
    }

    #[Route('/api/v1/metrics', name: 'metrics', methods: ['GET'])]
    public function metrics(Request $request): Response
    {
        $token = (string) ($this->metricsToken ?? '');
        if ($token === '') {
            return new Response("metrics disabled: set METRICS_TOKEN\n", Response::HTTP_FORBIDDEN, ['Content-Type' => 'text/plain']);
        }
        if (!hash_equals($token, (string) $request->headers->get('X-Metrics-Token', ''))) {
            return new Response("forbidden\n", Response::HTTP_FORBIDDEN, ['Content-Type' => 'text/plain']);
        }

        try {
            $lines = (int) $this->em->createQuery('SELECT COUNT(l.id) FROM App\\Entity\\Line l')->getSingleScalarResult();
            $activeLines = (int) $this->em->createQuery("SELECT COUNT(l.id) FROM App\\Entity\\Line l WHERE l.enabled = true AND (l.expiresAt IS NULL OR l.expiresAt > :now)")->setParameter('now', new \DateTimeImmutable())->getSingleScalarResult();
            $streams = (int) $this->em->createQuery('SELECT COUNT(s.id) FROM App\\Entity\\Stream s')->getSingleScalarResult();
            $enabledStreams = (int) $this->em->createQuery('SELECT COUNT(s.id) FROM App\\Entity\\Stream s WHERE s.enabled = true')->getSingleScalarResult();
            $healthyServers = (int) $this->em->createQuery('SELECT COUNT(s.id) FROM App\\Entity\\Server s WHERE s.enabled = true AND s.lastSeenAt >= :since')->setParameter('since', new \DateTimeImmutable('-90 seconds'))->getSingleScalarResult();
            $openTickets = (int) $this->em->createQuery("SELECT COUNT(t.id) FROM App\\Entity\\Ticket t WHERE t.status <> 'closed'")->getSingleScalarResult();
            $activeSessions = (int) $this->em->createQuery('SELECT COUNT(s.id) FROM App\\Entity\\LineSession s WHERE s.expiresAt > :now')->setParameter('now', new \DateTimeImmutable())->getSingleScalarResult();
            $auditEvents = (int) $this->em->createQuery('SELECT COUNT(a.id) FROM App\\Entity\\AuditLog a')->getSingleScalarResult();
        $providersOk = (int) $this->em->createQuery("SELECT COUNT(p.id) FROM App\\Entity\\Provider p WHERE p.enabled = true AND p.lastStatus = 'ok'")->getSingleScalarResult();
        $providersError = (int) $this->em->createQuery("SELECT COUNT(p.id) FROM App\\Entity\\Provider p WHERE p.enabled = true AND p.lastStatus = 'error'")->getSingleScalarResult();

        } catch (\Throwable $exception) {
            return new Response('metrics error: '.$exception->getMessage(), Response::HTTP_INTERNAL_SERVER_ERROR, ['Content-Type' => 'text/plain']);
        }

        $body = "# HELP fpc_up Panel process is serving metrics.\n# TYPE fpc_up gauge\nfpc_up 1\n"
            . "# HELP fpc_lines_total Lines in the install.\n# TYPE fpc_lines_total gauge\nfpc_lines_total $lines\n"
            . "# HELP fpc_lines_active Active, non-expired lines.\n# TYPE fpc_lines_active gauge\nfpc_lines_active $activeLines\n"
            . "# HELP fpc_streams_total Streams in the install.\n# TYPE fpc_streams_total gauge\nfpc_streams_total $streams\n"
            . "# HELP fpc_streams_enabled Enabled streams.\n# TYPE fpc_streams_enabled gauge\nfpc_streams_enabled $enabledStreams\n"
            . "# HELP fpc_servers_healthy Servers with a heartbeat in the last 90 seconds.\n# TYPE fpc_servers_healthy gauge\nfpc_servers_healthy $healthyServers\n"
            . "# HELP fpc_tickets_open Tickets not closed.\n# TYPE fpc_tickets_open gauge\nfpc_tickets_open $openTickets\n"
            . "# HELP fpc_line_sessions_active Active stream sessions.\n# TYPE fpc_line_sessions_active gauge\nfpc_line_sessions_active $activeSessions\n"
            . "# HELP fpc_audit_events_total Audit entries retained.\n# TYPE fpc_audit_events_total gauge\nfpc_audit_events_total $auditEvents\n"
            . "# HELP fpc_providers_ok Enabled providers with last check ok.\n# TYPE fpc_providers_ok gauge\nfpc_providers_ok $providersOk\n"
            . "# HELP fpc_providers_error Enabled providers with last check error.\n# TYPE fpc_providers_error gauge\nfpc_providers_error $providersError\n";

        return new Response($body, Response::HTTP_OK, ['Content-Type' => 'text/plain; version=0.0.4; charset=UTF-8']);
    }
}
