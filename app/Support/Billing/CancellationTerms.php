<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\TenantLifecycleService;
use Illuminate\Support\Carbon;

/**
 * What cancelling does to an academy's data, and on which dates.
 *
 * Built once and read by both the preview and the confirmation, so the screen that asks somebody
 * to decide and the answer they get afterwards cannot quote different dates. The retention window
 * is read from the service that enforces it rather than restated here: a disclosure whose dates
 * drift from the deletion that actually happens is worse than no disclosure, because it is
 * believed (SL-409).
 */
final readonly class CancellationTerms
{
    private function __construct(
        public Carbon $serviceEndsOn,
        public Carbon $readOnlyFrom,
        public Carbon $deletedOn,
        public bool $alreadyRequested,
        public ?string $finalInvoicePeriod,
    ) {}

    public static function for(Tenant $tenant, Subscription $subscription): self
    {
        // Cancelling is "do not renew": the period already paid for runs to its end.
        $serviceEndsOn = Carbon::parse($subscription->current_period_end->toDateString())->endOfDay();

        return new self(
            serviceEndsOn: $serviceEndsOn,
            readOnlyFrom: $serviceEndsOn->copy()->addDay()->startOfDay(),
            deletedOn: $serviceEndsOn->copy()->addDays(TenantLifecycleService::RETENTION_DAYS)->startOfDay(),
            alreadyRequested: $subscription->cancel_at_period_end,
            finalInvoicePeriod: self::finalInvoicePeriod($subscription),
        );
    }

    /**
     * Whether a bill is still coming, and for what. Somebody deciding whether to cancel today is
     * owed this: "cancelled" and "nothing more to pay" are not the same thing, and finding out
     * from an invoice three weeks later is how a cancellation becomes a complaint.
     */
    private static function finalInvoicePeriod(Subscription $subscription): ?string
    {
        if (! $subscription->entitlesService()) {
            return null;
        }

        $alreadyBilled = Invoice::query()
            ->whereDate('period_end', '>=', $subscription->current_period_end->toDateString())
            ->whereIn('status', [Invoice::ISSUED, Invoice::PAID])
            ->exists();

        return $alreadyBilled ? null : sprintf(
            '%s to %s',
            $subscription->current_period_start->toDateString(),
            $subscription->current_period_end->toDateString(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'already_requested' => $this->alreadyRequested,
            'service_ends_on' => $this->serviceEndsOn->toDateString(),
            'read_only_from' => $this->readOnlyFrom->toDateString(),
            'deleted_on' => $this->deletedOn->toDateString(),
            'retention_days' => TenantLifecycleService::RETENTION_DAYS,
            'final_invoice_period' => $this->finalInvoicePeriod,
            // Stated as what happens rather than as reassurance. Each line is a thing the system
            // does on a date above, and each one is enforced in code.
            'what_happens' => [
                sprintf(
                    'Everything keeps working until %s. Attendance, grades, reports and exports are unchanged.',
                    $this->serviceEndsOn->toDateString(),
                ),
                sprintf(
                    'From %s the academy becomes read-only. You can still sign in, read everything and take a copy. Nothing is deleted on this day.',
                    $this->readOnlyFrom->toDateString(),
                ),
                sprintf(
                    'On %s the academy and everything in it is deleted for good: learners, guardians, attendance, grades, notes, reports and invoices. This cannot be undone, and we cannot recover it for you afterwards.',
                    $this->deletedOn->toDateString(),
                ),
            ],
            'taking_your_data' => sprintf(
                'Ask us for a full export at any time up to %s and we will send you everything. '
                .'After that date there is nothing left to send.',
                $this->deletedOn->toDateString(),
            ),
            'undo' => sprintf(
                'You can undo this yourself until %s, and the account carries on as though nothing happened.',
                $this->serviceEndsOn->toDateString(),
            ),
        ];
    }
}
