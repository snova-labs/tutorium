<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operator;

use App\Models\ErrorEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What is broken, in the console (SL-414).
 *
 * Outstanding first and most recent at the top, because the question this answers is "is
 * anything wrong right now", not "what has ever gone wrong".
 */
final class ErrorController
{
    public function index(Request $request): JsonResponse
    {
        $events = ErrorEvent::query()
            ->unless($request->boolean('all'), fn ($q) => $q->whereNull('resolved_at'))
            ->when($request->filled('kind'), fn ($q) => $q->where('kind', $request->string('kind')))
            ->orderByDesc('last_seen_at')
            ->limit(200)
            ->get();

        return response()->json([
            'data' => [
                'errors' => $events->map(fn (ErrorEvent $e): array => $this->summary($e))->values(),
                'outstanding' => ErrorEvent::query()->whereNull('resolved_at')->count(),
                // So the console can say "recording is off" rather than "nothing is wrong",
                // which are the same empty list and mean opposite things.
                'recording' => (bool) config('errors.enabled', true),
                'alerting' => (bool) config('errors.alerts', true),
            ],
        ]);
    }

    /** Mark one as dealt with. The next occurrence clears it again — see ErrorTracker. */
    public function resolve(ErrorEvent $error): JsonResponse
    {
        $error->forceFill(['resolved_at' => now()])->save();

        return response()->json(['data' => $this->summary($error->refresh())]);
    }

    /** @return array<string, mixed> */
    private function summary(ErrorEvent $e): array
    {
        return [
            'id' => $e->getKey(),
            'kind' => $e->kind,
            'exception' => $e->exception,
            'message' => $e->message,
            'file' => $e->file,
            'line' => $e->line,
            'origin' => $e->origin,
            'tenant_id' => $e->tenant_id,
            'occurrences' => $e->occurrences,
            'first_seen_at' => $e->first_seen_at->toIso8601String(),
            'last_seen_at' => $e->last_seen_at->toIso8601String(),
            'resolved_at' => $e->resolved_at?->toIso8601String(),
        ];
    }
}
