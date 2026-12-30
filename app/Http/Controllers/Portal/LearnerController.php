<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Support\Attendance\AttendanceCalculator;
use App\Support\Grading\GradeBookCalculator;
use App\Support\Portal\PortalScope;
use App\Support\Settings\ResolutionScope;
use App\Support\Settings\SettingsResolver;
use App\Support\Time\PeriodService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One learner, as the people at home see them.
 *
 * The figures are not recomputed here. Attendance and grades come from the same calculators the
 * staff screens use, against the same period, so a parent and a teacher looking at the same week
 * cannot be shown two different percentages.
 */
final class LearnerController
{
    public function __construct(
        private readonly AttendanceCalculator $attendance,
        private readonly GradeBookCalculator $grades,
        private readonly PeriodService $periods,
        private readonly SettingsResolver $settings,
    ) {}

    public function show(Request $request, int $learner): JsonResponse
    {
        $scope = PortalScope::for($request);
        $found = $scope->learner($learner);

        // Not "forbidden": somebody else's child is not theirs to be told about, not even that
        // the record exists.
        abort_if($found === null, 404);

        $showsGrades = (bool) $this->settings->get('portal.shows_grades', ResolutionScope::tenant());

        $enrollments = $scope->enrollments()
            ->where('learner_id', $found->getKey())
            ->get()
            ->map(fn (Enrollment $enrollment) => $this->enrollment($enrollment, $showsGrades))
            ->all();

        return response()->json(['data' => [
            'learner' => [
                'id' => (int) $found->getKey(),
                'name' => $found->displayName(),
                'number' => $found->number,
            ],
            'shows_grades' => $showsGrades,
            'enrollments' => $enrollments,
        ]]);
    }

    /** @return array<string, mixed> */
    private function enrollment(Enrollment $enrollment, bool $showsGrades): array
    {
        $batch = $enrollment->batch;
        $period = $batch === null ? null : $this->periods->current($batch);

        return [
            'id' => (int) $enrollment->getKey(),
            'batch' => $batch?->name,
            'course' => $batch?->course?->name,
            'status' => $enrollment->status?->name,
            'period' => $period?->toArray(),
            'attendance' => $period === null
                ? null
                : $this->attendance->forPeriod($enrollment, $period)->toArray(),
            'grades' => $showsGrades && $period !== null
                ? $this->grades->forPeriod($enrollment, $period)->toArray()
                : null,
            'next_sessions' => $batch === null ? [] : $this->nextSessions($enrollment),
        ];
    }

    /**
     * The next few classes, so the answer to "is there a lesson on Thursday" is on the page.
     *
     * @return array<int, array<string, mixed>>
     */
    private function nextSessions(Enrollment $enrollment): array
    {
        return ClassSession::query()
            ->where('batch_id', $enrollment->batch_id)
            ->whereDate('session_local_date', '>=', now()->toDateString())
            ->orderBy('session_local_date')->orderBy('start_time_local')
            ->limit(5)
            ->get()
            ->map(fn (ClassSession $session) => [
                'date' => $session->session_local_date->toDateString(),
                'starts_at' => $session->start_time_local,
                'status' => $session->status->value,
            ])
            ->all();
    }
}
