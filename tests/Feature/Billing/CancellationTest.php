<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Services\TenantLifecycleService;
use App\Services\TenantProvisioner;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * SL-409. The point of the slice is that the customer is told what happens to their data and
 * when, BEFORE they confirm — so most of these tests are about the dates being both stated and
 * true. A disclosure that is merely reassuring is the failure mode here, not a passing test.
 */
final class CancellationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = app(TenantProvisioner::class)->provision([
            'name' => 'Sample Academy',
            'owner_name' => 'Sample Owner',
            'owner_email' => 'owner@sample.test',
            'password' => 'a-long-enough-password',
            'timezone' => 'Europe/Amsterdam',
            'preset_code' => 'blank',
        ])['tenant'];

        app(SubscriptionService::class)->subscribe($this->tenant, $this->plan());
    }

    #[Test]
    public function the_terms_are_readable_without_cancelling_anything(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);

        $terms = $this->getJson('/api/v1/billing/cancellation')->assertOk()->json('data');

        $this->assertFalse($terms['already_requested']);
        $this->assertSame(30, $terms['retention_days']);
        // Reading the terms must not be the act. Somebody weighing it up still has a subscription.
        $this->assertFalse($this->subscription()->cancel_at_period_end);
        $this->assertSame(Tenant::STATUS_TRIAL, $this->tenant->refresh()->status);
    }

    #[Test]
    public function the_terms_name_the_day_service_stops_and_the_day_the_data_goes(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);

        $periodEnd = $this->subscription()->current_period_end;

        $terms = $this->getJson('/api/v1/billing/cancellation')->assertOk()->json('data');

        $this->assertSame($periodEnd->toDateString(), $terms['service_ends_on']);
        $this->assertSame($periodEnd->addDay()->toDateString(), $terms['read_only_from']);
        $this->assertSame(
            $periodEnd->addDays(TenantLifecycleService::RETENTION_DAYS)->toDateString(),
            $terms['deleted_on'],
        );

        // Each date is said in words too, because a bare field is not a disclosure.
        $this->assertStringContainsString($terms['deleted_on'], implode(' ', $terms['what_happens']));
        $this->assertStringContainsString($terms['deleted_on'], $terms['taking_your_data']);
        $this->assertStringContainsString($terms['service_ends_on'], $terms['undo']);
    }

    #[Test]
    public function confirming_returns_the_same_terms_that_were_shown(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);

        $shown = $this->getJson('/api/v1/billing/cancellation')->assertOk()->json('data');
        $confirmed = $this->postJson('/api/v1/billing/cancel', ['reason' => 'Closing the school'])
            ->assertOk()->json('data');

        $this->assertTrue($confirmed['confirmed']);

        // The screen that asked and the answer that came back cannot quote different dates.
        foreach (['service_ends_on', 'read_only_from', 'deleted_on', 'what_happens', 'taking_your_data'] as $key) {
            $this->assertSame($shown[$key], $confirmed[$key], "The confirmation changed {$key}.");
        }
    }

    #[Test]
    public function the_terms_say_so_once_cancellation_has_been_asked_for(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);

        $this->postJson('/api/v1/billing/cancel')->assertOk();

        $this->assertTrue($this->getJson('/api/v1/billing/cancellation')->assertOk()->json('data.already_requested'));
    }

    #[Test]
    public function a_bill_still_to_come_is_disclosed_before_confirming(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);

        $terms = $this->getJson('/api/v1/billing/cancellation')->assertOk()->json('data');

        // "Cancelled" and "nothing more to pay" are not the same thing, and the difference is
        // what turns a cancellation into a complaint.
        $this->assertSame(
            sprintf(
                '%s to %s',
                $this->subscription()->current_period_start->toDateString(),
                $this->subscription()->current_period_end->toDateString(),
            ),
            $terms['final_invoice_period'],
        );
    }

    #[Test]
    public function nothing_happens_before_the_paid_period_runs_out(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);
        $this->postJson('/api/v1/billing/cancel')->assertOk();

        app(SubscriptionService::class)->endDueCancellations();

        // The customer paid through the end of the period and was told so. Taking the account
        // away early would make that statement false.
        $this->assertNotSame(Subscription::CANCELLED, $this->subscription()->status);
        $this->assertSame(Tenant::STATUS_TRIAL, $this->tenant->refresh()->status);
        $this->assertNull($this->tenant->refresh()->purge_after);
    }

    #[Test]
    public function the_account_goes_read_only_on_the_day_the_customer_was_given(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);
        $terms = $this->postJson('/api/v1/billing/cancel')->assertOk()->json('data');

        $this->travelTo(Carbon::parse($terms['read_only_from'])->startOfDay());
        app(SubscriptionService::class)->endDueCancellations();

        $tenant = $this->tenant->refresh();
        $this->assertSame(Tenant::STATUS_CANCELLED, $tenant->status);
        $this->assertFalse($tenant->isOperational());
        $this->assertSame(Subscription::CANCELLED, $this->subscription()->status);
    }

    #[Test]
    public function the_data_is_kept_until_the_day_the_customer_was_given(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);
        $terms = $this->postJson('/api/v1/billing/cancel')->assertOk()->json('data');

        $this->travelTo(Carbon::parse($terms['read_only_from'])->startOfDay());
        app(SubscriptionService::class)->endDueCancellations();

        // The promised deletion date is the date the purge guard actually enforces. If these two
        // ever drift apart, the customer was told a date that nothing honours.
        $this->assertSame(
            $terms['deleted_on'],
            $this->tenant->refresh()->purge_after?->toDateString(),
        );
    }

    #[Test]
    public function the_sweep_records_why_the_account_changed_in_the_customers_own_log(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);
        $terms = $this->postJson('/api/v1/billing/cancel')->assertOk()->json('data');

        $this->travelTo(Carbon::parse($terms['read_only_from'])->startOfDay());
        app(SubscriptionService::class)->endDueCancellations();

        $entry = app(TenantContext::class)->runAs($this->tenant, fn () => AuditLog::query()
            ->where('action', 'status_changed')->latest('id')->first());

        $this->assertNotNull($entry);
        $this->assertSame(AuditLog::ACTOR_SYSTEM, $entry->actor_type);
        $this->assertStringContainsString($terms['deleted_on'], $entry->after['reason']);
    }

    #[Test]
    public function the_sweep_can_run_twice_in_a_day_without_moving_the_deletion_date(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);
        $terms = $this->postJson('/api/v1/billing/cancel')->assertOk()->json('data');

        $this->travelTo(Carbon::parse($terms['read_only_from'])->startOfDay());
        app(SubscriptionService::class)->endDueCancellations();
        $first = $this->tenant->refresh()->purge_after?->toDateString();

        $this->travelTo(Carbon::parse($terms['read_only_from'])->addDays(3));
        $this->assertSame(['ended' => 0], app(SubscriptionService::class)->endDueCancellations());
        $this->assertSame($first, $this->tenant->refresh()->purge_after?->toDateString());
    }

    #[Test]
    public function undoing_before_the_period_ends_leaves_nothing_scheduled(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);
        $terms = $this->postJson('/api/v1/billing/cancel')->assertOk()->json('data');

        app(SubscriptionService::class)->resume($this->tenant);

        $this->travelTo(Carbon::parse($terms['read_only_from'])->startOfDay());
        app(SubscriptionService::class)->endDueCancellations();

        $this->assertSame(Tenant::STATUS_TRIAL, $this->tenant->refresh()->status);
        $this->assertNull($this->tenant->refresh()->purge_after);
    }

    #[Test]
    public function the_undo_the_terms_promise_is_one_the_customer_can_actually_do(): void
    {
        Sanctum::actingAs($this->owner(), ['staff']);
        $terms = $this->postJson('/api/v1/billing/cancel')->assertOk()->json('data');

        $this->assertStringContainsString('undo this yourself', $terms['undo']);
        $this->postJson('/api/v1/billing/resume')->assertOk();

        $this->assertFalse($this->subscription()->cancel_at_period_end);

        // And the account survives the date it would otherwise have gone read-only on.
        $this->travelTo(Carbon::parse($terms['read_only_from'])->startOfDay());
        app(SubscriptionService::class)->endDueCancellations();
        $this->assertSame(Tenant::STATUS_TRIAL, $this->tenant->refresh()->status);
    }

    #[Test]
    public function reading_the_terms_needs_permission_to_manage_billing(): void
    {
        app(RolesAndPermissionsSeeder::class)->run($this->tenant);

        $teacher = app(TenantContext::class)->runAs($this->tenant, function (): User {
            $user = User::factory()->create(['is_active' => true]);
            $user->syncRoles(['Teacher']);

            return $user->fresh();
        });

        Sanctum::actingAs($teacher, ['staff']);

        $this->getJson('/api/v1/billing/cancellation')->assertForbidden();
        $this->postJson('/api/v1/billing/cancel')->assertForbidden();
        $this->postJson('/api/v1/billing/resume')->assertForbidden();
    }

    private function subscription(): Subscription
    {
        return app(TenantContext::class)->runAs(
            $this->tenant,
            fn (): Subscription => Subscription::query()->latest('id')->firstOrFail(),
        );
    }

    private function plan(): Plan
    {
        return Plan::query()->create([
            'code' => 'starter', 'name' => 'Starter', 'currency' => 'EUR',
            'unit_price_minor' => 200, 'minimum_charge_minor' => 0,
        ]);
    }

    private function owner(): User
    {
        app(RolesAndPermissionsSeeder::class)->run($this->tenant);

        return app(TenantContext::class)->runAs($this->tenant, function (): User {
            $user = User::factory()->create(['is_active' => true, 'scope_all_branches' => true]);
            $user->syncRoles([config('permissions.owner_role', 'Owner')]);

            return $user->fresh();
        });
    }
}
