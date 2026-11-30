<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\AuditLog;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Records mutating API calls with the authenticated actor, tenant, IP and
 * resulting status. Request bodies are deliberately not stored: they can
 * contain passwords, line secrets or tokens.
 */
final class AuditSubscriber implements EventSubscriberInterface
{
    private const MUTATING = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'onResponse'];
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $method = strtoupper($request->getMethod());
        $path = $request->getPathInfo();
        if (!in_array($method, self::MUTATING, true) || !str_starts_with($path, '/api/v1') || $path === '/api/v1/auth/login') {
            return;
        }

        try {
            $user = $this->security->getUser();
            $actor = $user instanceof User ? $user : null;
            $log = new AuditLog(
                $actor?->tenant(),
                $actor,
                $method,
                $path,
                $event->getResponse()->getStatusCode(),
                $request->getClientIp(),
            );
            $this->em->persist($log);
            $this->em->flush();
        } catch (\Throwable) {
            // Auditing must never turn a successful request into a 500.
        }
    }
}
