<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Models\EnrollmentStatus;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Services\EntitlementService;
use App\Services\InvoiceDocument;
use App\Services\LicenceService;
use App\Services\MeteringService;
use App\Support\Billing\Entitlement;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What a customer sees about their own usage and bill.
 */
final class UsageController
{
    public function __construct(
        private readonly MeteringService $metering,
        private readonly EntitlementService $entitlements,
        private readonly LicenceService $licences,
        private readonly TenantContext $tenancy,
        private readonly InvoiceDocument $documents,
    ) {}

    /**
     * The live meter.
     *
     * Returned with the counting rules alongside the number, because the whole point is that an
     * invoice is never the first time a customer meets the figure (FR-MTR-3).
     */
    public function meter(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('billing.manage') || $request->user()->can('dashboard.tenant'), 403);

        $tenant = $this->tenancy->require();

        return response()->json([
            'data' => [
                'meter' => $this->metering->liveMeter($tenant),
                // The definition, on the customer's own screen rather than in a contract clause.
                'what_counts' => [
                    'counted' => EnrollmentStatus::query()->billable()->pluck('name'),
                    'not_counted' => EnrollmentStatus::query()
                        ->where('is_active_for_billing', false)->pluck('name'),
                    'rules' => [
                        'A learner in three classes counts once.',
                        'A learner who joins and leaves inside a period counts for that period.',
                        'Archived, completed and withdrawn learners never count. Keeping history is free.',
                        'Sample data is excluded.',
                    ],
                ],
                'plan' => $this->planSummary(),
                // Self-hosted only, and null everywhere else: the licence, and the one sentence
                // worth reading today. A cap that fills up must say so while there is still time
                // to do something about it, not on the day an enrollment is refused.
                'licence' => $this->licences->status(),
            ],
        ]);
    }

    public function invoices(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('billing.manage'), 403);

        return response()->json([
            'data' => Invoice::query()
                ->with(['snapshot', 'lines'])
                ->latest('period_start')
                ->get()
                ->map(fn (Invoice $invoice) => $invoice->figures() + [
                    // Where the same figures can be had as a document to file (SL-410).
                    'download' => route('api.usage.invoices.pdf', $invoice->number),
                ]),
        ]);
    }

    /**
     * The same invoice, as a document.
     *
     * Addressed by invoice number rather than by id: it is what the customer quotes in an email
     * and what their accounts department files it under, and it is unique per tenant anyway.
     */
    public function invoicePdf(Request $request, string $number): Response
    {
        abort_unless($request->user()->can('billing.manage'), 403);

        // Scoped to the tenant by BelongsToTenant, so another academy's invoice number is a 404
        // here rather than somebody else's figures.
        $invoice = Invoice::query()->where('number', $number)->firstOrFail();

        return response($this->documents->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->number.'.pdf"',
        ]);
    }

    /** @return array<string, mixed> */
    private function planSummary(): array
    {
        $subscription = Subscription::query()->with('plan')->latest('id')->first();

        return [
            'name' => $subscription?->plan->name,
            'status' => $subscription?->status,
            'source' => $this->entitlements->sourceName(),
            'entitlements' => collect($this->entitlements->all())
                ->map(fn (Entitlement $e) => $e->toArray())
                ->values(),
        ];
    }
}
