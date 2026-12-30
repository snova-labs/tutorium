<?php

declare(strict_types=1);

namespace App\Support\People;

use App\Models\Learner;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The learners a person is looking at: the filters they chose, and the ones they did not.
 *
 * SL-412 asks that an export match the screen. The only way to be sure of that is for there to be
 * one query behind both, so a filter added to the list cannot be forgotten on the way out. The
 * list paginates what this returns; the export walks all of it.
 *
 * The scoping at the end is not a filter the person chose, and it is the one that matters most: a
 * teacher sees the learners in the batches they teach. An export that skipped it would hand over
 * the whole roll.
 */
final class LearnerIndexQuery
{
    /** @return Builder<Learner> */
    public function build(Request $request, User $viewer): Builder
    {
        $query = Learner::query()->with(['status', 'guardians'])->orderBy('legal_name');

        if ($request->filled('q')) {
            $query->search($request->string('q')->toString());
        }

        if ($request->filled('status_id')) {
            $query->where('status_id', $request->integer('status_id'));
        }

        if (! $viewer->can('learners.update') && ! $viewer->scope_all_branches) {
            $query->whereHas('enrollments.batch.teachers', fn (Builder $q) => $q->whereKey($viewer->getKey()));
        }

        return $query;
    }
}
