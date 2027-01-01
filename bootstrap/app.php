<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use App\Http\Controllers\Operator\AuthController as OperatorAuthController;
use App\Http\Controllers\Portal\AuthController as PortalAuthController;
use App\Http\Controllers\Webhook\PaymentWebhookController;
use App\Http\Middleware\EnsureOperator;
use App\Http\Middleware\EnsurePortalAccess;
use App\Http\Middleware\PreserveFloatTypes;
use App\Http\Middleware\RestrictImpersonatedAccess;
use App\Models\ErrorEvent;
use App\Support\Errors\ErrorTracker;
use App\Support\Http\TrustedProxies;
use App\Support\Tenancy\RequiresTenant;
use App\Support\Tenancy\ResolveTenant;
use App\Support\Tenancy\TenancyException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            // Probes sit outside the web group so they never start a session or bind a tenant.
            Route::get('up', [HealthController::class, 'live'])->name('health.live');
            Route::get('ready', [HealthController::class, 'ready'])->name('health.ready');

            // The payment provider's callback. Outside both the web group (no session, no CSRF,
            // no tenant resolution) and the API group: the caller is the provider, not a user, and
            // the controller verifies the signature before reading anything.
            Route::post('webhooks/payments', [PaymentWebhookController::class, 'handle'])
                ->name('webhooks.payments');

            // Operator sign-in comes before the console guard: there is no token yet.
            Route::middleware('api')->prefix('operator/v1/auth')->group(function (): void {
                Route::post('login', [OperatorAuthController::class, 'login'])
                    ->middleware('throttle:10,1')->name('operator.auth.login');
            });

            Route::middleware(['api', 'auth:operator', 'operator'])
                ->prefix('operator/v1')
                ->group(base_path('routes/operator.php'));

            // Portal sign-in, like the operators', comes before the guard: there is no token yet.
            // Throttled hard: the address is all a stranger needs to start asking for codes.
            Route::middleware('api')->prefix('portal/v1/auth')->group(function (): void {
                Route::post('code', [PortalAuthController::class, 'requestCode'])
                    ->middleware('throttle:10,1')->name('portal.auth.code');
                Route::post('token', [PortalAuthController::class, 'token'])
                    ->middleware('throttle:10,1')->name('portal.auth.token');
            });

            Route::middleware(['api', 'auth:portal', 'tenant.resolve', 'portal'])
                ->prefix('portal/v1')
                ->group(function (): void {
                    Route::post('auth/logout', [PortalAuthController::class, 'logout'])
                        ->name('portal.auth.logout');

                    Route::group([], base_path('routes/portal.php'));
                });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a tunnel or reverse proxy, which addresses may report the client and the scheme.
        $middleware->trustProxies(at: TrustedProxies::parse(env('TRUSTED_PROXIES')));

        // On the web the session has already resolved the user by the time this runs, so the
        // tenant can be bound for the whole group.
        $middleware->web(append: [ResolveTenant::class]);

        // On the API the user only exists after auth:sanctum, so tenant resolution is applied
        // per route group *after* authentication rather than globally. Binding it globally would
        // silently leave every API request with no tenant — and a query that finds nothing.
        $middleware->alias([
            'tenant.resolve' => ResolveTenant::class,
            'tenant' => RequiresTenant::class,
            'operator' => EnsureOperator::class,
            'portal' => EnsurePortalAccess::class,
        ]);
        $middleware->api(append: [RestrictImpersonatedAccess::class, PreserveFloatTypes::class]);

        // The tenant must be bound before route model binding runs: a {session} or {batch} looked
        // up with no tenant bound fails closed and the request becomes a 404. Placing it just
        // before SubstituteBindings keeps it after authentication, which it needs for the user.
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenant::class);

        // The sign-in route is called sign-in; the framework's default redirect looks for "login"
        // and turned every guest visit to a signed-in page into a 500.
        $middleware->redirectGuestsTo(fn () => route('sign-in'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Everything worth reporting is also recorded and alerted on, so that a broken release
        // is noticed by us rather than by a customer (SL-414). This runs alongside the normal
        // log, not instead of it, and ErrorTracker swallows its own failures: an error inside
        // the error tracker must never replace the one being reported.
        $exceptions->report(function (Throwable $e): void {
            if (! (bool) config('errors.enabled', true)) {
                return;
            }

            app(ErrorTracker::class)->record($e, ErrorEvent::EXCEPTION, [
                'origin' => ErrorTracker::origin(),
            ]);
        });

        // A tenancy failure is a programming error, not something to explain to a caller: loud
        // in the logs, generic on screen.
        $exceptions->render(function (TenancyException $e) {
            report($e);

            return response()->json(['message' => 'Request could not be completed.'], 500);
        });
    })

    ->create();
