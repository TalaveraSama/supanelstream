<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\MaintenanceService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class MaintenanceSubscriber implements EventSubscriberInterface
{
    private const ALLOWED = [
        '/api/v1/auth/login',
        '/api/v1/system/maintenance',
        '/healthz',
    ];

    public function __construct(private readonly MaintenanceService $maintenance)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 100]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->maintenance->active()) {
            return;
        }
        $path = $event->getRequest()->getPathInfo();
        if (str_starts_with($path, '/api/v1/') && !in_array($path, self::ALLOWED, true)) {
            $event->setResponse(new JsonResponse([
                'type' => 'about:blank',
                'title' => 'Maintenance',
                'status' => 503,
                'detail' => 'The panel is in maintenance mode. Try again shortly.',
            ], 503));
        }
    }
}
