<?php

declare(strict_types=1);

namespace Tests\Feature\Localisation;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Settings\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which language the interface is read in (SL-512).
 *
 * The client decides what words to draw. What the server owes it is an answer to "which
 * language", for the academy and for the person, on the payload every screen already fetches —
 * so that reading in Arabic costs no extra request.
 */
final class InterfaceLanguageTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = app(TenantContext::class)->withoutScoping(
            fn () => Tenant::factory()->create(['slug' => 'language', 'status' => Tenant::STATUS_ACTIVE]),
        );

        app(RolesAndPermissionsSeeder::class)->run($this->tenant);
    }

    #[Test]
    public function an_academy_that_has_set_nothing_reads_english(): void
    {
        $language = app(TenantContext::class)->runAs(
            $this->tenant,
            fn () => app(SettingsResolver::class)->get('locale.language'),
        );

        $this->assertSame('en', $language);
    }

    #[Test]
    public function the_academy_language_reaches_the_client_on_the_payload_it_already_fetches(): void
    {
        $user = $this->owner();

        app(TenantContext::class)->runAs($this->tenant, function (): void {
            app(SettingsResolver::class)->set('locale.language', 'ar');
        });

        $payload = $this->actingAs($user)->getJson('/api/v1/me')->assertOk()->json('data');

        // Set once by the academy, read by everybody in it: nobody has to choose a language
        // for themselves for the academy to work in its own.
        $this->assertSame('ar', $payload['tenant']['locale']);
        $this->assertNull($payload['locale']);
    }

    #[Test]
    public function a_persons_own_language_travels_beside_the_academys(): void
    {
        $user = $this->owner(['locale' => 'ar']);

        $payload = $this->actingAs($user)->getJson('/api/v1/me')->assertOk()->json('data');

        // Both are sent and the client prefers the person's. Somebody hired across a border
        // reads their own language at an academy that works in another, which is ordinary.
        $this->assertSame('ar', $payload['locale']);
        $this->assertSame('en', $payload['tenant']['locale']);
    }

    #[Test]
    public function one_academys_language_is_not_another_s(): void
    {
        $other = app(TenantContext::class)->withoutScoping(
            fn () => Tenant::factory()->create(['slug' => 'language-other', 'status' => Tenant::STATUS_ACTIVE]),
        );

        app(TenantContext::class)->runAs($this->tenant, function (): void {
            app(SettingsResolver::class)->set('locale.language', 'ar');
        });

        // Read, then read: the order that matters. The resolver is scoped to a request, but one
        // request serves many academies, because every nightly sweep walks them with runAs. A
        // write empties the cache, so only a read can leave one academy's rows sitting in it for
        // the next academy to find — which is exactly what a sweep does.
        $resolver = app(SettingsResolver::class);

        $first = app(TenantContext::class)->runAs($this->tenant, fn () => $resolver->get('locale.language'));
        $second = app(TenantContext::class)->runAs($other, fn () => $resolver->get('locale.language'));

        $this->assertSame('ar', $first);
        $this->assertSame('en', $second);
    }

    #[Test]
    public function only_languages_somebody_has_finished_translating_are_offered(): void
    {
        $entry = null;

        foreach (config('settings.screen') as $group) {
            $entry = $group['keys']['locale.language'] ?? $entry;
        }

        $this->assertNotNull($entry, 'locale.language belongs on the settings screen.');
        $this->assertSame('choice', $entry['type']);
        // A half-translated interface reads as broken rather than unfinished, so a language is
        // not offered until its catalogue is complete.
        $this->assertSame(['en' => 'English'], $entry['choices']);
    }

    /** @param array<string, mixed> $attributes */
    private function owner(array $attributes = []): User
    {
        return app(TenantContext::class)->runAs($this->tenant, function () use ($attributes): User {
            $user = User::factory()->create($attributes);
            $user->assignRole('Owner');

            return $user;
        });
    }
}
