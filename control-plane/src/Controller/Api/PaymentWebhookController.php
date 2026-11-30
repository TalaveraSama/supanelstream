<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Invoice;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Generic external payment webhook. Providers sign the raw JSON body with
 * HMAC-SHA256 and send X-Payment-Signature. The handler is idempotent.
 */
final class PaymentWebhookController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ?string $secret = null,
    ) {
    }

    #[Route('/api/v1/payments/webhook', name: 'api_payments_webhook', methods: ['POST'])]
    public function webhook(Request $request): JsonResponse
    {
        $raw = (string) $request->getContent();
        $signature = (string) $request->headers->get('X-Payment-Signature', '');
        if (($this->secret ?? '') === '' || $signature === '' || !hash_equals(hash_hmac('sha256', $raw, (string) $this->secret), strtolower($signature))) {
            return new JsonResponse(['detail' => 'Invalid signature.'], Response::HTTP_UNAUTHORIZED);
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['invoice_id'])) {
            return new JsonResponse(['detail' => 'invoice_id is required.'], 422);
        }
        try {
            $invoice = $this->em->find(Invoice::class, Uuid::fromString((string) $data['invoice_id']));
        } catch (\InvalidArgumentException) {
            $invoice = null;
        }
        if (!$invoice instanceof Invoice) {
            return new JsonResponse(['detail' => 'Invoice not found.'], 404);
        }
        if ($invoice->status() === 'paid') {
            return new JsonResponse(['status' => 'already_paid', 'invoice_id' => $invoice->id()->toRfc4122()]);
        }
        $amount = (int) ($data['amount_cents'] ?? 0);
        if ($amount < $invoice->totalCents()) {
            return new JsonResponse(['detail' => 'Amount is lower than the invoice total.'], 422);
        }

        $invoice->markPaidWithRef(isset($data['transaction_id']) ? (string) $data['transaction_id'] : null);
        $this->em->flush();

        return new JsonResponse([
            'status' => 'paid',
            'invoice_id' => $invoice->id()->toRfc4122(),
            'payment_ref' => $invoice->paymentRef(),
        ]);
    }
}
