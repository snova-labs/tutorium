<?php

declare(strict_types=1);

namespace App\Support\Portal;

use App\Models\Enrollment;
use App\Models\Learner;
use App\Models\Report;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * The one answer to "what may this person see".
 *
 * Every portal endpoint asks this and nothing else. A read that found its own way to a learner
 * would be a leak of somebody's child, so there is deliberately one chokepoint rather than a
 * permission check copied into each controller.
 */
final class PortalScope
{
    public function __construct(private readonly PortalSubject $subject) {}

    /**
     * The scope for whoever made this request.
     *
     * Built per request from the authenticated principal, and deliberately not bound in the
     * container: a scope is one person's reach, and shared state that holds one person's reach
     * is a leak waiting for the next request. EnsurePortalAccess has already refused anybody who
     * is not a portal subject, so the check here is the belt to its braces.
     */
    public static function for(Request $request): self
    {
        $subject = Auth::guard('portal')->user();

        abort_unless($subject instanceof PortalSubject, 403);

        return new self($subject);
    }

    public function subject(): PortalSubject
    {
        return $this->subject;
    }

    /**
     * @return Collection<int, Learner>
     */
    public function learners(): Collection
    {
        return $this->subject->portalLearners();
    }

    /** @return array<int, int> */
    public function learnerIds(): array
    {
        return $this->learners()->map(fn (Learner $l) => (int) $l->getKey())->all();
    }

    /** The learner behind an id, or null — never an exception, so a probe cannot tell them apart. */
    public function learner(int $id): ?Learner
    {
        return $this->learners()->first(fn (Learner $l) => (int) $l->getKey() === $id);
    }

    /**
     * Enrollments of the learners they may see.
     *
     * Terminal enrollments are kept: a parent whose child left in March can still read what
     * happened up to March, which is the half of the record they most often come looking for.
     *
     * @return Builder<Enrollment>
     */
    public function enrollments(): Builder
    {
        return Enrollment::query()
            ->whereIn('learner_id', $this->learnerIds() ?: [0])
            ->with(['batch.course', 'status', 'learner']);
    }

    /**
     * Reports the academy has actually sent.
     *
     * Generation is not publication. A report is drafted, often reviewed, and only then posted;
     * until a delivery of it has been sent, nobody outside the academy has seen it, and the
     * portal is not the place where that first happens.
     *
     * @return Builder<Report>
     */
    public function sentReports(): Builder
    {
        return Report::query()
            ->whereIn('enrollment_id', $this->enrollments()->select('enrollments.id'))
            ->whereHas('deliveries', fn (Builder $q) => $q->where('status', 'sent'))
            ->with(['enrollment.learner', 'enrollment.batch', 'period'])
            ->orderByDesc('generated_at');
    }
}
