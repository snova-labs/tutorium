<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BillingProfile;
use App\Models\Invoice;
use App\Support\Pdf\PdfOptions;
use App\Support\Pdf\PdfRenderer;
use Illuminate\Contracts\View\Factory as ViewFactory;

/**
 * An invoice as a document an accounts department can file (SL-410).
 *
 * Every figure comes from Invoice::figures(), the same set the API returns, so the page cannot
 * quietly disagree with the screen the customer was looking at when they clicked download. This
 * class lays those figures out; it does not compute any of them.
 *
 * Rendered from the invoice's own stored columns rather than from live usage, so a download six
 * months later shows the figures that were billed, not what the roster looks like today — the same
 * reasoning as re-rendering a report from its snapshot.
 */
final class InvoiceDocument
{
    public function __construct(
        private readonly PdfRenderer $pdf,
        private readonly ViewFactory $views,
    ) {}

    public function pdf(Invoice $invoice): string
    {
        return $this->pdf->render($this->html($invoice), new PdfOptions(title: $invoice->number));
    }

    /** The same page before the PDF engine sees it: what the layout is checked against. */
    public function html(Invoice $invoice): string
    {
        // An invoice always belongs to an academy — tenant_id is not nullable — so this is the
        // name to head the document with.
        $academy = (string) $invoice->tenant()->value('name');
        $profile = BillingProfile::query()->first();

        return $this->views->make('billing.invoice', [
            'figures' => $invoice->figures(),
            // The legal name the customer gave for their invoices, falling back to the academy's
            // own name — the same order the payment provider uses, so one customer is one name
            // wherever they see it.
            'billTo' => $profile instanceof BillingProfile && $profile->legal_name !== null && $profile->legal_name !== ''
                ? $profile->legal_name
                : $academy,
            'billEmail' => $profile instanceof BillingProfile ? $profile->billing_email : null,
            'taxId' => $profile instanceof BillingProfile ? $profile->tax_id : null,
            'address' => $profile instanceof BillingProfile ? $this->addressLines($profile) : [],
            'academy' => $academy,
        ])->render();
    }

    /**
     * The stored address as lines to print.
     *
     * Addresses are held as a free-shaped array because countries disagree about what an address
     * is; printing whatever strings it holds, in order, is the only version of this that does not
     * assume a country.
     *
     * @return list<string>
     */
    private function addressLines(BillingProfile $profile): array
    {
        $lines = [];

        foreach ((array) $profile->address as $value) {
            if (is_string($value) && trim($value) !== '') {
                $lines[] = trim($value);
            }
        }

        if ($profile->country !== null && $profile->country !== '') {
            $lines[] = $profile->country;
        }

        return $lines;
    }
}
