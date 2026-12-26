<?php

declare(strict_types=1);

namespace Tests\Feature\Licensing;

use App\Models\IssuedLicence;
use App\Models\Operator;
use App\Services\LicenceService;
use App\Support\Licensing\Licence;
use App\Support\Licensing\LicenceFile;
use App\Support\Licensing\LicenceProblem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * SL-503: issuing a licence from the operator console.
 *
 * The test that matters is the round trip. A licence is only worth anything if the customer's
 * install accepts it, so these issue through the console and then read the result back exactly
 * as a self-hosted server would — same class, same public key, same enforcement.
 */
final class LicenceIssuingTest extends TestCase
{
    use RefreshDatabase;

    private string $public;

    private string $secret;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        // A fresh pair per test: no key of ours is ever committed, not even to a fixture.
        [$this->public, $this->secret] = LicenceFile::keypair();

        config(['licence.signing_key' => $this->secret]);

        $this->token = Operator::factory()->create(['name' => 'Sample Operator'])
            ->createToken('console', ['console'])->plainTextToken;
    }

    #[Test]
    public function an_issued_licence_is_one_a_customers_install_accepts(): void
    {
        $response = $this->issue([
            'licensee' => 'Sunrise Academy',
            'issued_on' => '2026-01-01',
            'expires_on' => '2027-01-01',
            'max_learners' => 500,
            'features' => ['sso' => true, 'api_access' => true],
            'notes' => 'Three branches, annual.',
        ])->assertCreated();

        $response->assertJsonPath('data.licence.id', 'LIC-2026-0001')
            ->assertJsonPath('data.licence.max_learners', 500)
            ->assertJsonPath('data.file_name', 'LIC-2026-0001.json');

        // Now be the customer: a self-hosted install, with the public half of our key.
        $licence = $this->asInstalledOn($this->download('LIC-2026-0001'));

        $this->assertNotNull($licence, 'The install refused a licence this console issued.');
        $this->assertSame('LIC-2026-0001', $licence->id);
        $this->assertSame('Sunrise Academy', $licence->licensee);
        $this->assertSame(500, $licence->maxLearners);
        $this->assertSame('2026-01-01', $licence->issuedOn->toDateString());
        $this->assertSame('2027-01-01', $licence->expiresOn->toDateString());
        $this->assertSame(['sso' => true, 'api_access' => true], $licence->features);
        $this->assertSame('Three branches, annual.', $licence->notes);
    }

    #[Test]
    public function a_licence_with_no_cap_is_unlimited_rather_than_zero(): void
    {
        // Expiring well away, so the only thing that could warn here is the cap.
        $this->issue(['max_learners' => null, 'expires_on' => '2030-01-01'])->assertCreated();

        $path = $this->install($this->download('LIC-2026-0001'));
        config(['platform.mode' => 'self_hosted', 'licence.path' => $path, 'licence.public_key' => $this->public]);
        $this->app->forgetInstance(LicenceService::class);

        $this->assertNull(app(LicenceService::class)->licence()?->maxLearners);

        // Unlimited, not a cap of zero: with ten thousand learners there are still places left,
        // and the install says so rather than refusing the next enrolment.
        $status = app(LicenceService::class)->status(learnersNow: 10_000);

        $this->assertNull($status['places_left']);
        $this->assertNull($status['warning']);
        $this->assertTrue($status['ok']);

        File::delete($path);
    }

    #[Test]
    public function a_licence_signed_by_anyone_else_is_refused_by_the_install(): void
    {
        $this->issue()->assertCreated();
        $envelope = $this->download('LIC-2026-0001');

        // The same claims, signed with a key that is not the one this release trusts. Proof that
        // the signature is what the install checks, not the shape of the file.
        [, $theirSecret] = LicenceFile::keypair();
        $claims = json_decode((string) base64_decode((string) json_decode($envelope, true)['payload'], true), true);
        $forged = LicenceFile::sign($claims, $theirSecret);

        $this->assertNotNull($this->asInstalledOn($envelope));
        $this->assertNull($this->asInstalledOn($forged), 'A licence signed with a foreign key was accepted.');
    }

    #[Test]
    public function the_cap_it_was_issued_with_is_the_cap_the_install_enforces(): void
    {
        $this->issue(['max_learners' => 3])->assertCreated();

        $path = $this->install($this->download('LIC-2026-0001'));
        config(['platform.mode' => 'self_hosted', 'licence.path' => $path, 'licence.public_key' => $this->public]);
        $this->app->forgetInstance(LicenceService::class);

        // Not a re-test of SL-501's enforcement: this asserts the number travelled intact from
        // the form the operator filled in to the install that has to live by it.
        $status = app(LicenceService::class)->status(learnersNow: 3);

        $this->assertSame(3, $status['licence']['max_learners']);
        $this->assertSame(0, $status['places_left']);

        File::delete($path);
    }

    #[Test]
    public function the_console_refuses_to_issue_without_a_signing_key(): void
    {
        config(['licence.signing_key' => '']);

        $this->issue()
            ->assertStatus(503)
            ->assertJsonPath('message', fn (string $m): bool => str_contains($m, 'LICENCE_SIGNING_KEY'));

        // Nothing half-made: no row claiming a licence exists that no customer can be sent.
        $this->assertSame(0, IssuedLicence::query()->count());
    }

    #[Test]
    public function a_licence_that_expires_before_it_is_issued_is_rejected_at_the_form(): void
    {
        $this->issue(['issued_on' => '2026-06-01', 'expires_on' => '2026-05-31'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('expires_on');

        $this->assertSame(0, IssuedLicence::query()->count());
    }

    #[Test]
    public function identifiers_run_in_sequence_within_the_year_they_were_issued(): void
    {
        $this->issue(['issued_on' => '2026-02-01'])->assertJsonPath('data.licence.id', 'LIC-2026-0001');
        $this->issue(['issued_on' => '2026-09-09'])->assertJsonPath('data.licence.id', 'LIC-2026-0002');
        $this->issue(['issued_on' => '2027-01-02', 'expires_on' => '2028-01-02'])
            ->assertJsonPath('data.licence.id', 'LIC-2027-0001');
        $this->issue(['issued_on' => '2026-11-01'])->assertJsonPath('data.licence.id', 'LIC-2026-0003');
    }

    #[Test]
    public function downloading_twice_hands_over_the_same_bytes(): void
    {
        $this->issue()->assertCreated();

        // Re-signing identical claims produces a different file. A customer comparing the licence
        // they were sent twice must not find two different things.
        $this->assertSame($this->download('LIC-2026-0001'), $this->download('LIC-2026-0001'));
    }

    #[Test]
    public function the_console_is_closed_to_anyone_without_an_operator_token(): void
    {
        $this->postJson('/operator/v1/licences', ['licensee' => 'Nobody'])->assertUnauthorized();
        $this->getJson('/operator/v1/licences')->assertUnauthorized();

        $this->assertSame(0, IssuedLicence::query()->count());
    }

    #[Test]
    public function the_list_puts_the_renewals_worth_chasing_at_the_top(): void
    {
        $this->issue(['licensee' => 'Later Academy', 'expires_on' => '2030-01-01']);
        $this->issue(['licensee' => 'Sooner Academy', 'expires_on' => '2026-03-01']);

        $this->withToken($this->token)->getJson('/operator/v1/licences')
            ->assertOk()
            ->assertJsonPath('data.licences.0.licensee', 'Sooner Academy')
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.signing_key_configured', true);
    }

    #[Test]
    public function a_list_of_feature_names_is_refused_rather_than_signed_into_nothing(): void
    {
        // The natural mistake, and the one that used to cost a customer a feature they had paid
        // for: ["sso"] signs, verifies, and reads back on their server under the key 0.
        $this->issue(['features' => ['sso', 'reports']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('features');

        $this->issue(['features' => ['sso' => 'yes']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('features.sso');

        $this->assertSame(0, IssuedLicence::query()->count());
    }

    #[Test]
    public function a_named_feature_reaches_the_customers_install_under_that_name(): void
    {
        $id = $this->issue(['features' => ['sso' => true, 'exports' => false]])
            ->assertCreated()
            ->json('data.licence.id');

        $licence = $this->asInstalledOn($this->download($id));

        $this->assertNotNull($licence);
        $this->assertTrue($licence->entitlements()['sso']);
        $this->assertFalse($licence->entitlements()['exports']);
    }

    #[Test]
    public function a_number_taken_between_reading_and_writing_is_retried_not_returned_as_an_error(): void
    {
        // What two operators issuing at the same instant produce, and what lockForUpdate() cannot
        // prevent when there is no row yet to lock: nextId() reads, and by the time the insert
        // lands the number has gone. The listener below reproduces exactly that, once.
        $taken = (string) $this->issue()->assertCreated()->json('data.licence.id');
        $collided = false;

        IssuedLicence::creating(function (IssuedLicence $licence) use (&$collided, $taken): void {
            if (! $collided) {
                $collided = true;
                $licence->licence_id = $taken;
            }
        });

        try {
            $second = (string) $this->issue()->assertCreated()->json('data.licence.id');
        } finally {
            IssuedLicence::flushEventListeners();
        }

        $this->assertTrue($collided, 'The clash this test is about never happened.');
        $this->assertNotSame($taken, $second);
        $this->assertSame(2, IssuedLicence::query()->count());

        // And the licence that came back is a real one, not a half-written row from the attempt
        // that failed: the customer's install still accepts it.
        $this->assertNotNull($this->asInstalledOn($this->download($second)));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return TestResponse<JsonResponse>
     */
    private function issue(array $overrides = []): TestResponse
    {
        return $this->withToken($this->token)->postJson('/operator/v1/licences', $overrides + [
            'licensee' => 'Sunrise Academy',
            'issued_on' => '2026-01-01',
            'expires_on' => '2027-01-01',
            'max_learners' => 500,
        ]);
    }

    private function download(string $licenceId): string
    {
        return $this->withToken($this->token)
            ->get('/operator/v1/licences/'.$licenceId.'/file')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="'.$licenceId.'.json"')
            ->content();
    }

    /** Read an envelope the way a customer's server reads it, returning null if it is refused. */
    private function asInstalledOn(string $envelope): ?Licence
    {
        $path = $this->install($envelope);

        try {
            return LicenceFile::read($path, $this->public);
        } catch (LicenceProblem) {
            return null;
        } finally {
            File::delete($path);
        }
    }

    private function install(string $envelope): string
    {
        $path = storage_path('framework/testing/licence-'.bin2hex(random_bytes(4)).'.json');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $envelope);

        return $path;
    }
}
