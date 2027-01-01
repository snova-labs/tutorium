<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Models\Guardian;
use App\Models\Learner;
use App\Models\Tenant;
use App\Notifications\SignInCodeNotification;
use App\Services\SampleDataService;
use App\Services\TenantProvisioner;
use App\Support\Settings\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Getting in: an address the academy already holds, and a code sent to it.
 */
final class PortalSignInTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->tenant = $this->academy('Sample Academy', 'portal-one');
        $this->openPortal($this->tenant);
    }

    #[Test]
    public function a_guardian_signs_in_with_a_code_sent_to_the_address_on_file(): void
    {
        $guardian = $this->aGuardian();

        $this->postJson('/portal/v1/auth/code', ['email' => $guardian->email])->assertStatus(202);

        Notification::assertSentTo($guardian, SignInCodeNotification::class);

        $response = $this->postJson('/portal/v1/auth/token', [
            'email' => $guardian->email,
            'code' => $this->codeFor($guardian),
        ])->assertOk();

        $response->assertJsonPath('data.sessions.0.academy', 'Sample Academy');
        $response->assertJsonPath('data.sessions.0.kind', 'guardian');
        $this->assertNotEmpty($response->json('data.sessions.0.token'));

        $this->withToken((string) $response->json('data.sessions.0.token'))
            ->getJson('/portal/v1/me')
            ->assertOk()
            ->assertJsonPath('data.viewer.kind', 'guardian');
    }

    #[Test]
    public function the_portal_stays_shut_until_the_academy_opens_it(): void
    {
        $closed = $this->academy('Closed Academy', 'portal-closed');
        $guardian = $this->aGuardian($closed);

        $this->postJson('/portal/v1/auth/code', ['email' => $guardian->email])->assertStatus(202);

        Notification::assertNothingSent();

        $this->postJson('/portal/v1/auth/token', ['email' => $guardian->email, 'code' => '123456'])
            ->assertStatus(422);
    }

    #[Test]
    public function asking_for_a_code_answers_the_same_way_for_an_address_nobody_has(): void
    {
        $known = $this->postJson('/portal/v1/auth/code', ['email' => $this->aGuardian()->email]);
        $stranger = $this->postJson('/portal/v1/auth/code', ['email' => 'nobody@example.test']);

        $known->assertStatus(202);
        $stranger->assertStatus(202);
        $this->assertSame($known->json('data.message'), $stranger->json('data.message'));
    }

    #[Test]
    public function a_wrong_code_is_refused(): void
    {
        $guardian = $this->aGuardian();
        $this->postJson('/portal/v1/auth/code', ['email' => $guardian->email]);

        $this->postJson('/portal/v1/auth/token', ['email' => $guardian->email, 'code' => '000000'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    #[Test]
    public function switching_guardians_off_closes_their_portal_and_opens_the_learners(): void
    {
        $adults = $this->academy('Adult Academy', 'portal-adults');
        $this->openPortal($adults);
        $this->setSetting($adults, 'people.guardians_enabled', false);

        $guardian = $this->aGuardian($adults);

        // What switching guardians off actually looks like: nobody else is receiving this
        // person's reports, so the reports — and the portal — are addressed to them.
        $learner = $this->withEmail($adults);
        app(TenantContext::class)->runAs($adults, fn () => $learner->guardians()->detach());

        $this->postJson('/portal/v1/auth/code', ['email' => $guardian->email])->assertStatus(202);
        Notification::assertNotSentTo($guardian, SignInCodeNotification::class);

        $this->postJson('/portal/v1/auth/code', ['email' => (string) $learner->email])->assertStatus(202);
        Notification::assertSentTo($learner, SignInCodeNotification::class);

        $this->postJson('/portal/v1/auth/token', [
            'email' => $learner->email,
            'code' => $this->codeFor($learner),
        ])->assertOk()->assertJsonPath('data.sessions.0.kind', 'learner');
    }

    #[Test]
    public function a_learner_whose_guardian_gets_the_reports_has_no_portal_of_their_own(): void
    {
        // Their guardian is the one on the portal. Two doors into one child's record, one of them
        // held by a nine-year-old, is not what an academy asked for by switching the portal on.
        $learner = $this->withEmail($this->tenant);

        $this->postJson('/portal/v1/auth/code', ['email' => (string) $learner->email])->assertStatus(202);

        Notification::assertNotSentTo($learner, SignInCodeNotification::class);
    }

    #[Test]
    public function one_address_at_two_academies_opens_both_and_joins_neither(): void
    {
        $other = $this->academy('Second Academy', 'portal-two');
        $this->openPortal($other);

        $here = $this->aGuardian();
        $there = $this->aGuardian($other);

        // The same inbox, linked in both: one parent, two academies on this platform.
        app(TenantContext::class)->runAs($other, fn () => $there->forceFill(['email' => $here->email])->save());

        $this->postJson('/portal/v1/auth/code', ['email' => $here->email])->assertStatus(202);

        /** @var array<int, array{academy: string, token: string}> $sessions */
        $sessions = $this->postJson('/portal/v1/auth/token', [
            'email' => $here->email,
            'code' => $this->codeFor($here),
        ])->assertOk()->json('data.sessions');

        $this->assertCount(2, $sessions);
        $this->assertSame(
            ['Sample Academy', 'Second Academy'],
            collect(array_column($sessions, 'academy'))->sort()->values()->all(),
        );

        // Each token reaches its own academy's children and no others.
        $names = [];

        foreach ($sessions as $session) {
            // The guard memoizes the person it resolved; a second signed-in request inside one
            // test would otherwise be answered as the first one.
            $this->app['auth']->forgetGuards();

            $body = $this->withToken((string) $session['token'])->getJson('/portal/v1/me')->assertOk()->json('data');

            // Each token answers for its own academy, and sees only the children linked there.
            $this->assertSame($session['academy'], $body['academy']['name']);
            $names[(string) $session['academy']] = array_column($body['learners'], 'id');
        }

        $this->assertEmpty(array_intersect($names['Sample Academy'], $names['Second Academy']));
    }

    #[Test]
    public function a_staff_token_does_not_open_the_portal(): void
    {
        $owner = app(TenantContext::class)->withoutScoping(
            fn () => $this->tenant->users()->firstOrFail(),
        );

        $this->withToken($owner->createToken('staff', ['staff'])->plainTextToken)
            ->getJson('/portal/v1/me')
            ->assertForbidden();
    }

    #[Test]
    public function access_ends_when_the_link_does_rather_than_when_the_token_expires(): void
    {
        $guardian = $this->aGuardian();
        $this->postJson('/portal/v1/auth/code', ['email' => $guardian->email]);
        $token = (string) $this->postJson('/portal/v1/auth/token', [
            'email' => $guardian->email, 'code' => $this->codeFor($guardian),
        ])->json('data.sessions.0.token');

        $this->withToken($token)->getJson('/portal/v1/me')->assertOk();

        $this->setSetting($this->tenant, 'portal.enabled', false);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/portal/v1/me')->assertForbidden();
    }

    private function academy(string $name, string $slug): Tenant
    {
        $provisioned = app(TenantProvisioner::class)->provision([
            'name' => $name,
            'owner_name' => $name.' Owner',
            'owner_email' => 'owner@'.$slug.'.test',
            'password' => 'a-long-enough-password',
            'timezone' => 'Asia/Kathmandu',
            'preset_code' => 'kids-tutoring-south-asia',
        ]);

        $tenant = $provisioned['tenant'];
        app(TenantContext::class)->runAs($tenant, fn () => app(SampleDataService::class)->load($tenant));

        return $tenant;
    }

    private function openPortal(Tenant $tenant): void
    {
        $this->setSetting($tenant, 'portal.enabled', true);
    }

    private function setSetting(Tenant $tenant, string $key, mixed $value): void
    {
        app(TenantContext::class)->runAs($tenant, fn () => app(SettingsResolver::class)->set($key, $value));
    }

    /**
     * A guardian with an address that belongs to this academy alone.
     *
     * The sample data gives every academy the same guardian addresses, which is the very case
     * one of these tests is about — so the rest say which academy they mean.
     */
    private function aGuardian(?Tenant $tenant = null): Guardian
    {
        $tenant ??= $this->tenant;

        return app(TenantContext::class)->runAs($tenant, function () use ($tenant): Guardian {
            $guardian = Guardian::query()->orderBy('id')->firstOrFail();
            $guardian->forceFill(['email' => 'guardian@'.$tenant->slug.'.test'])->save();

            return $guardian;
        });
    }

    /** A learner with an address of their own, which most children do not have. */
    private function withEmail(Tenant $tenant): Learner
    {
        return app(TenantContext::class)->runAs($tenant, function (): Learner {
            $learner = Learner::query()->orderBy('id')->firstOrFail();
            $learner->forceFill(['email' => 'learner.'.$learner->getKey().'@example.test'])->save();

            return $learner;
        });
    }

    private function codeFor(Guardian|Learner $subject): string
    {
        $code = null;

        Notification::assertSentTo(
            $subject,
            SignInCodeNotification::class,
            function (SignInCodeNotification $notification) use (&$code): bool {
                $code = $notification->code;

                return true;
            },
        );

        self::assertNotNull($code);

        return $code;
    }
}
