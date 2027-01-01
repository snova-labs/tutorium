<?php

declare(strict_types=1);

use App\Http\Controllers\Operator\AuthController;
use App\Http\Controllers\Operator\ErrorController;
use App\Http\Controllers\Operator\ImpersonationController;
use App\Http\Controllers\Operator\LicenceController;
use App\Http\Controllers\Operator\TenantController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Control plane
|--------------------------------------------------------------------------
|
| A separate route file behind a separate guard. Customers never reach these,
| and nothing here goes through tenant resolution — an operator is not a tenant
| user with extra permissions, they come through a different door entirely.
|
| Register in bootstrap/app.php:
|
|   ->withRouting(
|       ...
|       then: function () {
|           Route::middleware(['api', 'auth:operator', 'operator'])
//              Deliberately not under /api/v1 — this is not the product's API.
|               ->prefix('operator/v1')
|               ->group(base_path('routes/operator.php'));
|       },
|   )
|
*/

Route::get('tenants', [TenantController::class, 'index'])->name('operator.tenants.index');
Route::post('tenants', [TenantController::class, 'store'])->name('operator.tenants.store');
Route::get('tenants/{tenant}', [TenantController::class, 'show'])->name('operator.tenants.show');

Route::post('tenants/{tenant}/suspend', [TenantController::class, 'suspend'])->name('operator.tenants.suspend');
Route::post('tenants/{tenant}/reactivate', [TenantController::class, 'reactivate'])->name('operator.tenants.reactivate');
Route::post('tenants/{tenant}/cancel', [TenantController::class, 'cancel'])->name('operator.tenants.cancel');
Route::post('tenants/{tenant}/purge', [TenantController::class, 'purge'])->name('operator.tenants.purge');
Route::post('tenants/{tenant}/export', [TenantController::class, 'export'])->name('operator.tenants.export');

// Licences for self-hosted customers (SL-503). Issuing signs with the release key, so these
// routes do nothing at all on a machine without LICENCE_SIGNING_KEY — see docs/SELF-HOSTED-LICENCE.md.
Route::get('licences', [LicenceController::class, 'index'])->name('operator.licences.index');
Route::post('licences', [LicenceController::class, 'store'])->name('operator.licences.store');
Route::get('licences/{licence}', [LicenceController::class, 'show'])->name('operator.licences.show');
Route::get('licences/{licence}/file', [LicenceController::class, 'download'])->name('operator.licences.download');

Route::get('support-access', [ImpersonationController::class, 'index'])->name('operator.impersonation.index');
Route::post('tenants/{tenant}/support-access', [ImpersonationController::class, 'start'])
    ->name('operator.impersonation.start');
Route::post('support-access/{impersonation}/end', [ImpersonationController::class, 'end'])
    ->name('operator.impersonation.end');

// Setting up an authenticator app is an optional upgrade from emailed codes, done while signed in.
Route::post('auth/two-factor/enrol', [AuthController::class, 'enrol'])->name('operator.auth.two-factor.enrol');
Route::post('auth/two-factor/confirm', [AuthController::class, 'confirm'])
    ->middleware('throttle:10,1')->name('operator.auth.two-factor.confirm');
Route::post('auth/two-factor/recovery-codes', [AuthController::class, 'regenerateRecoveryCodes'])
    ->middleware('throttle:10,1')->name('operator.auth.two-factor.recovery-codes');
Route::post('auth/logout', [AuthController::class, 'logout'])->name('operator.auth.logout');

// What is broken right now (SL-414). Platform-wide: a fault belongs to the release, and the
// one worth looking at first is often the one hitting several academies at once.
Route::get('errors', [ErrorController::class, 'index'])->name('operator.errors.index');
Route::post('errors/{error}/resolve', [ErrorController::class, 'resolve'])->name('operator.errors.resolve');
