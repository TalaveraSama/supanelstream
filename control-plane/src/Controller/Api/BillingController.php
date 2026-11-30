<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Invoice;
use App\Entity\Plan;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WalletTransaction;
use App\Service\InvoicePdfService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class BillingController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly InvoicePdfService $pdf,
    ) {
    }

    #[Route('/api/v1/plans', name: 'api_plans_list', methods: ['GET'])]
    public function plans(): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $plans = $this->em->getRepository(Plan::class)->findBy(['tenant' => $tenant], ['priceCents' => 'ASC']);

        return new JsonResponse(['data' => array_map($this->presentPlan(...), $plans)]);
    }

    #[Route('/api/v1/plans', name: 'api_plans_create', methods: ['POST'])]
    public function createPlan(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['name'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'name is required.');
        }

        try {
            $plan = new Plan(
                $tenant,
                (string) $data['name'],
                (int) ($data['price_cents'] ?? 0),
                (int) ($data['duration_days'] ?? 30),
                (int) ($data['max_connections'] ?? 1),
            );
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $this->em->persist($plan);
        $this->em->flush();

        return new JsonResponse($this->presentPlan($plan), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/invoices', name: 'api_invoices_list', methods: ['GET'])]
    public function invoices(): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $invoices = $this->em->getRepository(Invoice::class)->findBy(['tenant' => $tenant], ['createdAt' => 'DESC'], 200);

        return new JsonResponse(['data' => array_map($this->presentInvoice(...), $invoices)]);
    }

    #[Route('/api/v1/invoices', name: 'api_invoices_create', methods: ['POST'])]
    public function createInvoice(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $data = json_decode($request->getContent(), true);
        $resellerId = is_array($data) ? ($data['reseller_id'] ?? null) : null;
        $planId = is_array($data) ? ($data['plan_id'] ?? null) : null;
        if (!is_string($resellerId) || !is_string($planId)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'reseller_id and plan_id are required.');
        }

        $reseller = $this->findReseller($resellerId, $tenant);
        $plan = $this->findPlan($planId, $tenant);
        if ($reseller === null || $plan === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Reseller or plan not found.');
        }

        $invoice = new Invoice(
            $tenant,
            $reseller,
            $plan,
            $plan->priceCents(),
            new \DateTimeImmutable('+' . $plan->durationDays() . ' days'),
            max(0, (int) (is_array($data) ? ($data['tax_cents'] ?? 0) : 0))
        );
        $this->em->persist($invoice);
        $this->em->flush();

        return new JsonResponse($this->presentInvoice($invoice), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/invoices/{id}/pay', name: 'api_invoices_pay', methods: ['POST'])]
    public function payInvoice(string $id): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        try {
            $invoice = $this->em->find(Invoice::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $invoice = null;
        }

        if (!$invoice instanceof Invoice || !$invoice->tenant()->id()->equals($tenant->id())) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Invoice not found.');
        }
        if ($invoice->status() === 'paid') {
            return new JsonResponse($this->presentInvoice($invoice));
        }

        try {
            $invoice->reseller()->debitCredit($invoice->totalCents());
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $invoice->markPaid();
        $this->em->persist(new WalletTransaction(
            $tenant,
            $invoice->reseller(),
            $invoice->totalCents(),
            'debit',
            $invoice->reseller()->creditCents(),
            'Invoice ' . $invoice->id()->toRfc4122()
        ));
        $this->em->flush();

        return new JsonResponse($this->presentInvoice($invoice));
    }

    #[Route('/api/v1/invoices/{id}/refund', name: 'api_invoices_refund', methods: ['POST'])]
    public function refundInvoice(string $id): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }
        try {
            $invoice = $this->em->find(Invoice::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $invoice = null;
        }
        if (!$invoice instanceof Invoice || !$invoice->tenant()->id()->equals($tenant->id())) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Invoice not found.');
        }
        try {
            $invoice->markRefunded();
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }
        $invoice->reseller()->addCredit($invoice->totalCents());
        $this->em->persist(new WalletTransaction(
            $tenant,
            $invoice->reseller(),
            $invoice->totalCents(),
            'credit',
            $invoice->reseller()->creditCents(),
            'Refund invoice ' . $invoice->id()->toRfc4122()
        ));
        $this->em->flush();

        return new JsonResponse($this->presentInvoice($invoice));
    }

    #[Route('/api/v1/invoices/{id}/renew', name: 'api_invoices_renew', methods: ['POST'])]
    public function renewInvoice(string $id): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }
        try {
            $invoice = $this->em->find(Invoice::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $invoice = null;
        }
        if (!$invoice instanceof Invoice || !$invoice->tenant()->id()->equals($tenant->id())) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Invoice not found.');
        }
        $plan = $invoice->plan();
        if ($plan === null) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invoice has no plan to renew.');
        }
        $renewal = new Invoice(
            $tenant,
            $invoice->reseller(),
            $plan,
            $plan->priceCents(),
            new \DateTimeImmutable('+' . $plan->durationDays() . ' days'),
            $invoice->taxCents()
        );
        $this->em->persist($renewal);
        $this->em->flush();

        return new JsonResponse($this->presentInvoice($renewal), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/invoices/{id}/pdf', name: 'api_invoices_pdf', methods: ['GET'])]
    public function invoicePdf(string $id): Response
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }
        try {
            $invoice = $this->em->find(Invoice::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $invoice = null;
        }
        if (!$invoice instanceof Invoice || !$invoice->tenant()->id()->equals($tenant->id())) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Invoice not found.');
        }

        return new Response($this->pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-' . $invoice->id()->toRfc4122() . '.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function findReseller(string $id, Tenant $tenant): ?User
    {
        try {
            $user = $this->em->find(User::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $user instanceof User && $user->tenant()->id()->equals($tenant->id())
            && in_array('ROLE_RESELLER', $user->getRoles(), true) ? $user : null;
    }

    private function findPlan(string $id, Tenant $tenant): ?Plan
    {
        try {
            $plan = $this->em->find(Plan::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $plan instanceof Plan && $plan->tenant()->id()->equals($tenant->id()) ? $plan : null;
    }

    private function tenant(): ?Tenant
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user->tenant() : null;
    }

    private function canManage(): bool
    {
        return $this->security->isGranted('ROLE_ADMIN');
    }

    /**
     * @return array<string, mixed>
     */
    private function presentPlan(Plan $plan): array
    {
        return [
            'id' => $plan->id()->toRfc4122(),
            'name' => $plan->name(),
            'price_cents' => $plan->priceCents(),
            'duration_days' => $plan->durationDays(),
            'max_connections' => $plan->maxConnections(),
            'enabled' => $plan->enabled(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentInvoice(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id()->toRfc4122(),
            'reseller_id' => $invoice->reseller()->id()->toRfc4122(),
            'reseller_email' => $invoice->reseller()->email(),
            'plan_id' => $invoice->plan()?->id()->toRfc4122(),
            'plan_name' => $invoice->plan()?->name(),
            'amount_cents' => $invoice->amountCents(),
            'tax_cents' => $invoice->taxCents(),
            'total_cents' => $invoice->totalCents(),
            'status' => $invoice->status(),
            'due_at' => $invoice->dueAt()->format(\DATE_ATOM),
            'paid_at' => $invoice->paidAt()?->format(\DATE_ATOM),
            'created_at' => $invoice->createdAt()->format(\DATE_ATOM),
        ];
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_FORBIDDEN ? 'Forbidden' : 'Validation failed',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
