<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Invoice;

/**
 * Small, dependency-free PDF 1.4 invoice writer. It intentionally emits only
 * one page with Helvetica text, which is enough for an auditable invoice.
 */
final class InvoicePdfService
{
    public function render(Invoice $invoice): string
    {
        $lines = [
            'Su Stream Panel',
            'Invoice ' . $invoice->id()->toRfc4122(),
            'Reseller: ' . $invoice->reseller()->email(),
            'Plan: ' . ($invoice->plan()?->name() ?? 'Custom'),
            'Subtotal: ' . $this->money($invoice->amountCents()),
            'Tax: ' . $this->money($invoice->taxCents()),
            'Total: ' . $this->money($invoice->totalCents()),
            'Status: ' . $invoice->status(),
            'Due: ' . $invoice->dueAt()->format('Y-m-d'),
            'Issued: ' . $invoice->createdAt()->format('Y-m-d'),
        ];

        $content = "BT\n/F1 12 Tf\n50 760 Td\n";
        foreach ($lines as $index => $line) {
            if ($index > 0) {
                $content .= "0 -22 Td\n";
            }
            $content .= '(' . $this->escape($line) . ") Tj\n";
        }
        $content .= "ET\n";

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . 'endstream',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";

        return $pdf;
    }

    private function money(int $cents): string
    {
        return '$' . number_format($cents / 100, 2, '.', '');
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ''], $value);
    }
}
