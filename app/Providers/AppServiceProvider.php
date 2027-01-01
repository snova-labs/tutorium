<?php

declare(strict_types=1);

namespace App\Providers;

use App\Auth\TenantUserProvider;
use App\Models\ErrorEvent;
use App\Models\PersonalAccessToken;
use App\Support\Errors\ErrorTracker;
use App\Support\Payments\FakePaymentProvider;
use App\Support\Payments\ManualPaymentProvider;
use App\Support\Payments\PaymentProvider;
use App\Support\Payments\StripePaymentProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One instance per process: it remembers which throwables it has already recorded, and
        // a fresh instance each time would forget, which is how one dead job becomes two rows.
        $this->app->singleton(ErrorTracker::class);

        // Which provider takes money is configuration (config/payments.php); no billing code asks.
        $this->app->singleton(PaymentProvider::class, fn (): PaymentProvider => match (config('payments.provider')) {
            'stripe' => new StripePaymentProvider(
                new StripeClient(['api_key' => config('payments.stripe.secret')]),
                (string) config('payments.stripe.webhook_secret'),
            ),
            'manual' => new ManualPaymentProvider,
            'fake' => new FakePaymentProvider,
            default => throw new InvalidArgumentException('Unknown payment provider: '.config('payments.provider')),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The demo page: its status is checked every few seconds while a build runs, so it gets a
        // limit of its own, apart from the password-guarded changes.
        RateLimiter::for('demo-status', fn (Request $request) => Limit::perMinute(60)->by('demo-status|'.$request->ip()));
        RateLimiter::for('demo-change', fn (Request $request) => Limit::perMinute(5)->by('demo-change|'.$request->ip()));

        // Who is signed in decides the tenant, so finding them cannot wait for a tenant to be bound.
        Auth::provider('tenant-eloquent', fn ($app, array $config): TenantUserProvider => new TenantUserProvider(
            $app['hash'],
            $config['model'],
        ));
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // A job that dies takes its work with it — a report never rendered, an invoice never
        // raised — and says nothing to anybody. Recording it beside the exceptions is what
        // makes both visible in one place (SL-414).
        Queue::failing(function (JobFailed $event): void {
            if (! (bool) config('errors.enabled', true)) {
                return;
            }

            app(ErrorTracker::class)->record($event->exception, ErrorEvent::FAILED_JOB, [
                'origin' => $event->job->resolveName(),
            ]);
        });
    }
}
