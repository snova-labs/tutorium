<?php

declare(strict_types=1);

namespace Tests\Feature\People;

use App\Console\Commands\LearnerColumnsCommand;
use App\Models\Batch;
use App\Models\Learner;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SampleDataService;
use App\Services\TenantProvisioner;
use App\Support\People\LearnerColumns;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * SL-412: the export is the list, as a file.
 *
 * The promise under test is one sentence — what is exported matches what is displayed — and the
 * failure it guards against is quiet. A filter added to the list and forgotten in the exporter
 * hands an academy a spreadsheet of people they did not ask for, and nothing says so: the file
 * downloads, opens, and looks right until somebody counts the rows.
 */
final class LearnerExportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $provisioned = app(TenantProvisioner::class)->provision([
            'name' => 'Sample Academy',
            'owner_name' => 'Sample Owner',
            'owner_email' => 'owner@sample.test',
            'password' => 'a-long-enough-password',
            'timezone' => 'Asia/Kathmandu',
            'preset_code' => 'kids-tutoring-south-asia',
        ]);

        $this->tenant = $provisioned['tenant'];
        $this->owner = $provisioned['owner'];

        app(TenantContext::class)->runAs($this->tenant, fn () => app(SampleDataService::class)->load($this->tenant));

        Sanctum::actingAs($this->owner, ['staff']);
    }

    #[Test]
    public function the_file_holds_exactly_the_people_the_search_showed(): void
    {
        $this->learnerNamed('Zebediah Quillfeather');

        $shown = $this->namesOnScreen(['q' => 'Quillfeather']);
        $exported = $this->namesInFile(['q' => 'Quillfeather']);

        $this->assertNotEmpty($shown, 'The search matched nobody, so this test would prove nothing.');
        $this->assertSame($shown, $exported);

        // And the search really narrowed things: otherwise an exporter ignoring filters entirely
        // would pass the comparison above.
        $this->assertLessThan(count($this->namesInFile([])), count($exported));
    }

    #[Test]
    public function a_status_filter_narrows_the_file_too(): void
    {
        $statusId = app(TenantContext::class)->runAs(
            $this->tenant,
            fn (): int => (int) Learner::query()->whereNotNull('status_id')->value('status_id'),
        );

        $shown = $this->namesOnScreen(['status_id' => $statusId]);
        $exported = $this->namesInFile(['status_id' => $statusId]);

        $this->assertNotEmpty($shown);
        $this->assertSame($shown, $exported);
    }

    #[Test]
    public function somebody_scoped_to_their_own_batches_exports_only_those(): void
    {
        // Learners nobody in this role teaches, so "only those" has something to exclude.
        $this->learnerNamed('Zebediah Quillfeather');
        $this->learnerNamed('Yolanda Ravensworth');

        Sanctum::actingAs($this->scopedExporter(), ['staff']);

        $shown = $this->namesOnScreen([]);
        $exported = $this->namesInFile([]);

        $this->assertSame($shown, $exported);

        // The scoping is not a filter anyone chose, and it is the one that matters: an export
        // that dropped it would hand a teacher the whole roll.
        $everyone = app(TenantContext::class)->runAs($this->tenant, fn (): int => Learner::query()->count());
        $this->assertLessThan($everyone, count($exported));
        $this->assertNotEmpty($exported);
    }

    #[Test]
    public function the_columns_are_the_ones_asked_for_in_catalogue_order(): void
    {
        // Asked for out of order on purpose: two people exporting the same columns should get
        // the same file, so the catalogue decides the order, not the query string.
        $rows = $this->rows(['columns' => ['status', 'number']]);

        $this->assertSame(['Number', 'Status'], $rows[0]);
        $this->assertCount(2, $rows[1]);
    }

    #[Test]
    public function the_columns_the_list_shows_by_default_are_the_ones_the_file_gets(): void
    {
        $rows = $this->rows([]);

        $headings = array_map(fn (string $key) => LearnerColumns::all()[$key], LearnerColumns::DEFAULT);
        $this->assertSame($headings, $rows[0]);
    }

    #[Test]
    public function the_interface_is_told_which_columns_exist(): void
    {
        // The chooser on screen and the exporter read one catalogue; a second list written in
        // the interface would be free to drift from this one.
        $response = $this->getJson('/api/v1/learners')->assertOk();

        $this->assertSame(LearnerColumns::all(), $response->json('columns'));
        $this->assertSame(LearnerColumns::DEFAULT, $response->json('default_columns'));
    }

    #[Test]
    public function the_catalogue_published_to_the_interface_is_current(): void
    {
        // The interface draws its table and its column chooser from this file. Left stale, a
        // column added here would never appear on screen while quietly appearing in exports.
        $this->assertSame(
            LearnerColumnsCommand::contents(),
            file_get_contents(base_path(LearnerColumnsCommand::PATH)),
            'Run: php artisan platform:learner-columns',
        );
    }

    #[Test]
    public function a_column_nobody_defined_is_refused_rather_than_left_blank(): void
    {
        $this->getJson('/api/v1/learners/export?columns[]=national_insurance_number')
            ->assertStatus(422);
    }

    #[Test]
    public function a_teacher_may_look_at_learners_but_not_carry_them_out_as_a_file(): void
    {
        $teacher = app(TenantContext::class)->runAs($this->tenant, function (): User {
            $user = User::factory()->create(['is_active' => true, 'scope_all_branches' => true]);
            $user->syncRoles(['Teacher']);

            return $user->fresh();
        });

        Sanctum::actingAs($teacher, ['staff']);

        // The role catalogue gives Teacher learners.view and withholds data.export. The list
        // still answers; only the file is refused.
        $this->getJson('/api/v1/learners')->assertOk();
        $this->getJson('/api/v1/learners/export')->assertForbidden();
    }

    #[Test]
    public function it_comes_back_as_a_csv_named_for_the_day(): void
    {
        $response = $this->get('/api/v1/learners/export')->assertOk();

        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString(
            'learners-'.now()->toDateString().'.csv',
            (string) $response->headers->get('Content-Disposition'),
        );
    }

    /**
     * Every name the list would show, across every page.
     *
     * @param array<string, mixed> $filters
     * @return list<string>
     */
    private function namesOnScreen(array $filters): array
    {
        $names = [];
        $page = 1;

        do {
            $response = $this->getJson('/api/v1/learners?'.http_build_query($filters + ['page' => $page]))
                ->assertOk();

            foreach ((array) $response->json('data') as $learner) {
                $names[] = $learner['name']['display'];
            }

            $last = (int) ($response->json('meta.last_page') ?? 1);
        } while ($page++ < $last);

        return $names;
    }

    /**
     * Every name in the exported file.
     *
     * @param array<string, mixed> $filters
     * @return list<string>
     */
    private function namesInFile(array $filters): array
    {
        $rows = $this->rows($filters + ['columns' => ['name']]);
        array_shift($rows);

        return array_map(fn (array $row): string => $row[0], $rows);
    }

    /**
     * The file, parsed.
     *
     * @param array<string, mixed> $filters
     * @return list<list<string>>
     */
    private function rows(array $filters): array
    {
        $response = $this->get('/api/v1/learners/export?'.http_build_query($filters))->assertOk();
        $csv = ltrim($response->streamedContent(), "\xEF\xBB\xBF");

        $rows = [];

        foreach (explode("\n", trim($csv)) as $line) {
            if ($line !== '') {
                $rows[] = str_getcsv(rtrim($line, "\r"), escape: '\\');
            }
        }

        return $rows;
    }

    private function learnerNamed(string $name): Learner
    {
        return app(TenantContext::class)->runAs(
            $this->tenant,
            fn (): Learner => Learner::factory()->create(['legal_name' => $name]),
        );
    }

    /**
     * Somebody who may export, but only sees their own batches.
     *
     * A composed role rather than a listed one: the catalogue's scoped role (Teacher) is
     * deliberately not allowed to export, and its exporting roles all see everybody. Academies
     * compose their own roles, so this is a shape a real one can have.
     */
    private function scopedExporter(): User
    {
        return app(TenantContext::class)->runAs($this->tenant, function (): User {
            $role = Role::findOrCreate('Branch assistant', 'web');
            $role->syncPermissions(['learners.view', 'data.export']);

            $user = User::factory()->create(['is_active' => true, 'scope_all_branches' => false]);
            $user->syncRoles([$role]);

            $batch = Batch::query()->firstOrFail();
            $batch->teachers()->syncWithoutDetaching([
                $user->getKey() => ['tenant_id' => $batch->tenant_id],
            ]);

            return $user->fresh();
        });
    }
}
