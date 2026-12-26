<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\IssuedLicence;
use App\Models\Operator;
use App\Support\Licensing\LicenceFile;
use App\Support\Licensing\LicenceProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Issuing a licence: the vendor half of SL-501 (SL-503).
 *
 * The claims are signed with the release's secret key and the resulting envelope is stored
 * verbatim. Verification on the customer's machine reads the same format from the same class, so
 * the thing we issue and the thing they check can never drift apart.
 *
 * What this deliberately does not do is decide policy. Which cap a customer bought, and for how
 * long, is a commercial answer; this takes it as given, writes it down, and signs it.
 */
final class LicenceIssuer
{
    /**
     * Sign and record a licence.
     *
     * @param array{licensee: string, issued_on: string, expires_on: string, max_learners?: int|null, features?: array<string, mixed>, notes?: string|null, tenant_id?: int|null} $attributes
     *
     * @throws RuntimeException when this installation holds no signing key
     * @throws LicenceProblem when the key it holds is not a key
     */
    public function issue(array $attributes, Operator $by): IssuedLicence
    {
        $secret = (string) config('licence.signing_key');

        if ($secret === '') {
            // Better a refusal than a licence signed with an improvised key: that one would be
            // accepted by nobody, and we would not find out until a customer told us.
            throw new RuntimeException(
                'No licence signing key is configured. Set LICENCE_SIGNING_KEY on the machine that '
                .'issues licences; it must be the secret half of the key published with the release.',
            );
        }

        $issuedOn = CarbonImmutable::parse($attributes['issued_on'])->startOfDay();
        $expiresOn = CarbonImmutable::parse($attributes['expires_on'])->startOfDay();
        $features = $attributes['features'] ?? [];
        $maxLearners = $attributes['max_learners'] ?? null;
        $notes = $attributes['notes'] ?? null;

        // Retried rather than locked. lockForUpdate() cannot lock a row that is not there yet, and
        // the first licence of a calendar year has none to lock: two operators issuing at that
        // moment would both read "no rows", both compute LIC-2027-0001, and the second would meet
        // the unique index as a 500. The index is what actually guarantees the number is unique,
        // so the honest answer is to let it do that and take the next one.
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->signOne($attributes, $by, $secret, $issuedOn, $expiresOn, $features, $maxLearners, $notes);
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 5) {
                    throw $e;
                }
            }
        }
    }

    /**
     * One attempt at allocating a number and signing against it.
     *
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $features
     */
    private function signOne(
        array $attributes,
        Operator $by,
        string $secret,
        CarbonImmutable $issuedOn,
        CarbonImmutable $expiresOn,
        array $features,
        ?int $maxLearners,
        ?string $notes,
    ): IssuedLicence {
        return DB::transaction(function () use ($attributes, $by, $secret, $issuedOn, $expiresOn, $features, $maxLearners, $notes): IssuedLicence {
            $licenceId = $this->nextId($issuedOn);

            $claims = [
                'id' => $licenceId,
                'licensee' => $attributes['licensee'],
                'issued_on' => $issuedOn->toDateString(),
                'expires_on' => $expiresOn->toDateString(),
                'max_learners' => $maxLearners,
                'features' => (object) $features,
            ];

            if ($notes !== null && $notes !== '') {
                $claims['notes'] = $notes;
            }

            $envelope = LicenceFile::sign($claims, $secret);

            return IssuedLicence::query()->create([
                'licence_id' => $licenceId,
                'licensee' => $attributes['licensee'],
                'tenant_id' => $attributes['tenant_id'] ?? null,
                'issued_on' => $issuedOn,
                'expires_on' => $expiresOn,
                'max_learners' => $maxLearners,
                'features' => $features,
                'notes' => $notes,
                'envelope' => $envelope,
                'public_key' => $this->publicKeyFor($secret),
                'issued_by_operator_id' => $by->getKey(),
            ]);
        });
    }

    /**
     * Read back what a customer's install will make of a licence.
     *
     * Issuing and verifying go through the same code, so this is not ceremony: it is the console
     * refusing to hand over a file it has not watched verify.
     */
    public function verify(IssuedLicence $licence): string
    {
        $path = tempnam(sys_get_temp_dir(), 'licence-');

        if ($path === false) {
            throw new RuntimeException('Cannot write a temporary file to check the licence against.');
        }

        try {
            file_put_contents($path, $licence->envelope);
            LicenceFile::read($path, $licence->public_key, (int) config('licence.grace_days'));
        } finally {
            @unlink($path);
        }

        return $licence->envelope;
    }

    /**
     * LIC-<year>-<four digits>, counted per calendar year of issue.
     *
     * The lock narrows the window where rows already exist; it is not the guarantee. That is the
     * unique index on licence_id, with issue() retrying when it fires.
     */
    private function nextId(CarbonImmutable $issuedOn): string
    {
        $prefix = sprintf('LIC-%s-', $issuedOn->format('Y'));

        $last = IssuedLicence::query()
            ->where('licence_id', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('licence_id')
            ->value('licence_id');

        $next = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /** The public half, derived rather than configured: the two cannot then disagree. */
    private function publicKeyFor(string $secretHex): string
    {
        $secret = @hex2bin($secretHex);

        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new LicenceProblem(sprintf(
                'The licence signing key is not %d hex characters. Copy it exactly as it was generated.',
                SODIUM_CRYPTO_SIGN_SECRETKEYBYTES * 2,
            ));
        }

        return bin2hex(sodium_crypto_sign_publickey_from_secretkey($secret));
    }
}
