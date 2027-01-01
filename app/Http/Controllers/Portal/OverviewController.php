<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Models\Enrollment;
use App\Models\Learner;
use App\Support\Portal\PortalScope;
use App\Support\Settings\ResolutionScope;
use App\Support\Settings\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use App\Support\Terminology\Terminology;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the portal opens on: who you are, and who you are here about.
 */
final class OverviewController
{
    public function __construct(
        private readonly TenantContext $tenancy,
        private readonly SettingsResolver $settings,
        private readonly Terminology $terminology,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $scope = PortalScope::for($request);
        $subject = $scope->subject();

        return response()->json(['data' => [
            'viewer' => [
                'name' => $subject->portalName(),
                'kind' => $subject->portalKind()->value,
                'email' => $subject->portalEmail(),
            ],
            'academy' => ['name' => (string) $this->tenancy->require()->name],
            // The portal borrows the academy's own words, so a parent reads "cohort" where the
            // academy says cohort and "class" where it says class.
            'terms' => $this->terminology->all(),
            'shows_grades' => $this->showsGrades(),
            'learners' => $scope->learners()
                ->map(fn (Learner $learner) => $this->learner($scope, $learner))
                ->values()
                ->all(),
        ]]);
    }

    /** @return array{id: int, name: string, number: ?string, enrollments: array<int, array<string, mixed>>} */
    private function learner(PortalScope $scope, Learner $learner): array
    {
        $enrollments = $scope->enrollments()
            ->where('learner_id', $learner->getKey())
            ->get()
            ->map(fn (Enrollment $enrollment) => [
                'id' => (int) $enrollment->getKey(),
                'batch' => $enrollment->batch?->name,
                'course' => $enrollment->batch?->course?->name,
                'status' => $enrollment->status?->name,
                'is_current' => ! $enrollment->status->is_terminal,
            ])
            ->all();

        return [
            'id' => (int) $learner->getKey(),
            'name' => $learner->displayName(),
            'number' => $learner->number,
            'enrollments' => $enrollments,
        ];
    }

    private function showsGrades(): bool
    {
        return (bool) $this->settings->get('portal.shows_grades', ResolutionScope::tenant());
    }
}
