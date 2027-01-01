<?php

declare(strict_types=1);

use App\Http\Controllers\Portal\LearnerController;
use App\Http\Controllers\Portal\OverviewController;
use App\Http\Controllers\Portal\ReportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Guardian and learner portal (SL-509, SL-510)
|--------------------------------------------------------------------------
|
| Read-only, and read-only by construction: there is no write verb in this
| file. A guardian cannot correct a mark, withdraw an enrollment or edit a
| note, because no route exists through which to try, rather than because a
| permission check says no.
|
| Separate from api/v1 on purpose. Those routes answer to staff permissions
| — `learners.view`, `grades.enter` — held by a User in a role. The person
| here holds no role and is not a user; bending every staff controller to
| accept a principal that has none is exactly how a portal leaks somebody
| else's child. The data path is still shared: these controllers call the
| same calculators, the same report renderer and the same settings as the
| staff screens, so the two can never drift apart.
|
*/

Route::get('me', [OverviewController::class, 'show'])->name('portal.me');
Route::get('learners/{learner}', [LearnerController::class, 'show'])
    ->whereNumber('learner')->name('portal.learners.show');
Route::get('reports', [ReportController::class, 'index'])->name('portal.reports.index');
Route::get('reports/{report}/download', [ReportController::class, 'download'])
    ->whereNumber('report')->name('portal.reports.download');
