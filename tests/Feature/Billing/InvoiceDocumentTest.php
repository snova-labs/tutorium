<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\BillingProfile;
use App\Models\IdSequence;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\PlanChange;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\UsageSnapshot;
use App\Models\User;
use App\Services\InvoiceComposer;
use App\Services\InvoiceDocument;
use App\Services\TenantProvisioner;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * SL-410: the invoice as a document an accounts department can file.
 *
 * The promise under test is narrow and worth being strict about: the figures on the document are
 * the figures the API hands out, down to the basis date of each line. A PDF that quietly disagrees
 * with the screen is worse than no PDF, because it is the one a customer forwards to their
 * accountant and nobody reconciles it until a dispute.
 */
final class InvoiceDocumentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = app(TenantProvisioner::class)->provision([
            'name' => 'Sample Academy',
            'owner_name' => 'Sample Owner',
            'owner_email' => 'owner@sample.test',
            'password' => 'a-long-enough-password',
            'timezone' => 'Asia/Kathmandu',
            'preset_code' => 'blank',
        ])['tenant'];

        // €2.00 per active learner, €40.00 minimum.
        $this->plan = Plan::query()->create([
            'code' => 'growth', 'name' => 'Growth', 'currency' => 'EUR',
            'unit_price_minor' => 200, 'minimum_charge_minor' => 4000,
        ]);

        app(TenantContext::class)->runAs($this->tenant, function (): void {
            Subscription::query()->create([
                'plan_id' => $this->plan->getKey(),
                'status' => Subscription::ACTIVE,
                'current_period_start' => '2026-08-01',
                'current_period_end' => '2026-08-31',
            ]);

            IdSequence::query()->firstOrCreate(
                ['entity' => 'invoice', 'scope_type' => 'tenant', 'scope_id' => null],
                ['prefix' => 'INV', 'separator' => '-', 'pad_width' => 5, 'next_number' => 1, 'is_active' => true],
            );
        });
    }

    #[Test]
    public function the_document_carries_the_same_figures_as_the_api(): void
    {
        // 15 learners at €2.00 is €30.00, under the €40.00 minimum — so subtotal, adjustment and
        // total are three different amounts. With a figure that happened to equal the total, an
        // assertion could pass on the wrong row and a missing one would go unnoticed.
        $this->measure('2026-08-14', 15);
        $invoice = $this->draft();

        Sanctum::actingAs($this->owner(), ['staff']);
        $payload = $this->getJson('/api/v1/usage/invoices')->assertOk()->json('data.0');

        $this->assertNotSame($payload['subtotal'], $payload['total']);

        $html = app(TenantContext::class)->runAs(
            $this->tenant,
            fn (): string => app(InvoiceDocument::class)->html($invoice),
        );

        // Row by row, not anywhere on the page: an amount that appears in the notes or in another
        // row would otherwise satisfy a bare substring check while its own cell was empty.
        $this->assertFigureOnRow($html, 'Subtotal', $payload['subtotal']);
        $this->assertFigureOnRow($html, 'Minimum charge adjustment', $payload['minimum_adjustment']);
        $this->assertFigureOnRow($html, 'Tax', $payload['tax']);
        $this->assertFigureOnRow($html, 'Total', $payload['total']);

        // The charged line carries the count, the day it came from and the unit price together.
        $row = $this->linesBody($html);

        foreach (['quantity', 'basis_date', 'unit_price'] as $key) {
            $this->assertStringContainsString(
                (string) $payload[$key],
                $row,
                sprintf('The charged line is missing the %s the API published.', $key),
            );
        }

        $this->assertStringContainsString($payload['number'], $html);
        $this->assertStringContainsString($payload['period']['start'], $html);
        $this->assertStringContainsString($payload['period']['end'], $html);

        // Including the reasoning: the notes are how the figure was explained when it was raised.
        foreach ((array) $payload['notes'] as $note) {
            $this->assertStringContainsString($note, $html);
        }
    }

    #[Test]
    public function every_line_keeps_the_day_its_own_count_came_from(): void
    {
        // A plan change inside the period splits the invoice into segments, and each segment is
        // counted on its own peak day. A document that showed only the headline basis date would
        // be untraceable for every line but the last.
        $this->measure('2026-08-05', 120);
        $this->measure('2026-08-25', 184);

        app(TenantContext::class)->runAs($this->tenant, function (): void {
            $cheaper = Plan::query()->create([
                'code' => 'starter', 'name' => 'Starter', 'currency' => 'EUR',
                'unit_price_minor' => 100, 'minimum_charge_minor' => 0,
            ]);

            $subscription = Subscription::query()->latest('id')->firstOrFail();

            PlanChange::query()->create([
                'subscription_id' => $subscription->getKey(),
                'from_plan_id' => $this->plan->getKey(),
                'to_plan_id' => $cheaper->getKey(),
                'direction' => 'down',
                'effective_on' => '2026-08-15',
                'applied_at' => now(),
            ]);

            $subscription->update(['plan_id' => $cheaper->getKey()]);
        });

        $invoice = $this->draft();
        $figures = app(TenantContext::class)->runAs($this->tenant, fn (): array => $invoice->figures());

        $html = app(TenantContext::class)->runAs(
            $this->tenant,
            fn (): string => app(InvoiceDocument::class)->html($invoice),
        );

        // Two segments, each counted on its own peak day — otherwise this test would pass on a
        // single-line invoice and prove nothing about per-line traceability.
        $this->assertCount(2, $figures['lines']);
        $this->assertNotSame($figures['lines'][0]['basis_date'], $figures['lines'][1]['basis_date']);

        foreach ($figures['lines'] as $line) {
            // The row for this line, not the page: both basis dates also appear in the notes, so
            // a check against the whole document would pass with the column blank.
            $row = $this->rowContaining($html, $line['description']);

            $this->assertStringContainsString((string) $line['quantity'], $row);
            $this->assertStringContainsString($line['amount'], $row);
            $this->assertStringContainsString((string) $line['basis_date'], $row);
        }
    }

    #[Test]
    public function the_endpoint_hands_over_a_pdf_named_after_the_invoice(): void
    {
        $this->measure('2026-08-14', 184);
        $invoice = $this->draft();

        Sanctum::actingAs($this->owner(), ['staff']);

        $response = $this->get('/api/v1/usage/invoices/'.$invoice->number.'/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="'.$invoice->number.'.pdf"');

        // Actual PDF bytes, not an HTML error page with a hopeful content type.
        $this->assertStringStartsWith('%PDF', $response->content());
    }

    #[Test]
    public function a_draft_says_on_the_document_that_it_is_not_payable(): void
    {
        $this->measure('2026-08-14', 184);
        $invoice = $this->draft();

        $this->assertSame(Invoice::DRAFT, $invoice->status);

        $html = app(TenantContext::class)->runAs(
            $this->tenant,
            fn (): string => app(InvoiceDocument::class)->html($invoice),
        );

        // Our own working figure until the period closes. One that reaches an accounts department
        // without saying so gets paid, and then corrected by credit note.
        $this->assertStringContainsString('not a request for payment', $html);
    }

    #[Test]
    public function it_is_addressed_to_the_legal_name_the_customer_gave(): void
    {
        $this->measure('2026-08-14', 184);
        $invoice = $this->draft();

        app(TenantContext::class)->runAs($this->tenant, fn () => BillingProfile::query()->create([
            'legal_name' => 'Sample Academy Holdings BV',
            'billing_email' => 'accounts@sample.test',
            'tax_id' => 'NL123456789B01',
            'country' => 'NL',
            'address' => ['Keizersgracht 1', '1015 Amsterdam'],
        ]));

        $html = app(TenantContext::class)->runAs(
            $this->tenant,
            fn (): string => app(InvoiceDocument::class)->html($invoice),
        );

        $this->assertStringContainsString('Sample Academy Holdings BV', $html);
        $this->assertStringContainsString('Keizersgracht 1', $html);
        $this->assertStringContainsString('NL123456789B01', $html);
        // The academy's own name still heads the document; the legal name is who it is billed to.
        $this->assertStringContainsString('Sample Academy', $html);
    }

    #[Test]
    public function another_academys_invoice_number_is_not_found_here(): void
    {
        $this->measure('2026-08-14', 184);
        $mine = $this->draft();

        $other = app(TenantProvisioner::class)->provision([
            'name' => 'Other Academy',
            'owner_name' => 'Other Owner',
            'owner_email' => 'owner@other.test',
            'password' => 'a-long-enough-password',
            'timezone' => 'UTC',
            'preset_code' => 'blank',
        ])['tenant'];

        $theirs = app(TenantContext::class)->runAs($other, fn (): Invoice => Invoice::factory()->create([
            'number' => 'INV-99999',
            'tenant_id' => $other->getKey(),
        ]));

        Sanctum::actingAs($this->owner(), ['staff']);

        $this->get('/api/v1/usage/invoices/'.$theirs->number.'/pdf')->assertNotFound();
        $this->get('/api/v1/usage/invoices/'.$mine->number.'/pdf')->assertOk();
    }

    #[Test]
    public function somebody_without_billing_permission_cannot_download_one(): void
    {
        $this->measure('2026-08-14', 184);
        $invoice = $this->draft();

        app(RolesAndPermissionsSeeder::class)->run($this->tenant);

        $teacher = app(TenantContext::class)->runAs($this->tenant, function (): User {
            $user = User::factory()->create(['is_active' => true]);
            $user->syncRoles(['Teacher']);

            return $user->fresh();
        });

        Sanctum::actingAs($teacher, ['staff']);

        $this->get('/api/v1/usage/invoices/'.$invoice->number.'/pdf')->assertForbidden();
    }

    /** The row of the totals table whose label is $label, asserted to carry $amount. */
    private function assertFigureOnRow(string $html, string $label, string $amount): void
    {
        $row = $this->rowContaining($html, $label);

        $this->assertStringContainsString(
            $amount,
            $row,
            sprintf('The "%s" row does not carry %s.', $label, $amount),
        );
    }

    /** The single <tr> containing $needle, so an assertion cannot drift to another row. */
    private function rowContaining(string $html, string $needle): string
    {
        preg_match_all('/<tr\b[^>]*>.*?<\/tr>/s', $html, $matches);

        foreach ($matches[0] as $row) {
            if (str_contains($row, $needle)) {
                return $row;
            }
        }

        $this->fail(sprintf('No row on the document mentions [%s].', $needle));
    }

    /** The body of the charged-lines table. */
    private function linesBody(string $html): string
    {
        preg_match('/<tbody>(.*?)<\/tbody>/s', $html, $matches);

        $this->assertNotEmpty($matches, 'The document has no table of charged lines.');

        return $matches[1];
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

    private function draft(): Invoice
    {
        return app(InvoiceComposer::class)->draft(
            $this->tenant,
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-08-31'),
        );
    }

    private function measure(string $date, int $count): UsageSnapshot
    {
        return app(TenantContext::class)->runAs($this->tenant, fn () => UsageSnapshot::query()->create([
            'snapshot_date' => $date,
            'active_learners' => $count,
        ]));
    }
}
