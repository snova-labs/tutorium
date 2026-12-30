<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Models\Report;
use App\Services\ReportService;
use App\Support\Portal\PortalScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The reports a family has been sent, kept where they can find them again.
 *
 * The complaint this answers is small and constant: the email was deleted, or went to an address
 * nobody reads any more, and the report with it. Nothing new is published here — a report appears
 * only once the academy has actually sent it.
 */
final class ReportController
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => PortalScope::for($request)->sentReports()
            ->with(['deliveries' => fn ($query) => $query->where('status', 'sent')])
            ->get()
            ->map(fn (Report $report) => [
                'id' => (int) $report->getKey(),
                'number' => $report->number,
                'learner' => $report->enrollment?->learner?->displayName(),
                'batch' => $report->enrollment?->batch?->name,
                'period' => $report->stats_snapshot['period']['label'] ?? null,
                'generated_at' => $report->generated_at->toIso8601String(),
                // When it reached them, not when it was made. A report can sit written for a
                // week before an academy sends it, and the portal's whole claim is that what is
                // here was sent.
                'sent_at' => $report->deliveries
                    ->pluck('sent_at')
                    ->filter()
                    ->sort()
                    ->last()?->toIso8601String(),
            ])
            ->all()]);
    }

    /**
     * The same PDF that was emailed, rebuilt from the frozen snapshot.
     *
     * Rebuilt rather than re-rendered from live records, so a correction made last week cannot
     * change what a parent reads in a report they were sent in March.
     */
    public function download(Request $request, int $report): Response
    {
        $found = PortalScope::for($request)->sentReports()->whereKey($report)->first();

        abort_if($found === null, 404);

        return response($this->reports->rerender($found), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$found->number.'.pdf"',
        ]);
    }
}
