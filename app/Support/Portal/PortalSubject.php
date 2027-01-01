<?php

declare(strict_types=1);

namespace App\Support\Portal;

use App\Enums\RecipientType;
use App\Models\Learner;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Laravel\Sanctum\NewAccessToken;

/**
 * Someone who may be given a read-only portal: a guardian, or an adult learner.
 *
 * Access is granted by linking, never by duplicating a person. A guardian with three children
 * here is still one record; signing in does not mint a user account, does not take a seat, and
 * does not appear in the team list. What they may see is derived from the links the academy
 * already maintains for sending reports home — so revoking a link revokes the access with it,
 * and nobody has to remember to do both.
 *
 * @phpstan-require-extends Model
 */
interface PortalSubject
{
    /** The address a sign-in code goes to, or null when there is none to send to. */
    public function portalEmail(): ?string;

    /** What to call them on screen. */
    public function portalName(): string;

    /**
     * The learners this person may read, which is the whole of their access.
     *
     * @return Collection<int, Learner>
     */
    public function portalLearners(): Collection;

    /** Which side of the link they are, in the same vocabulary the reports use. */
    public function portalKind(): RecipientType;

    /** The academy the link belongs to. A portal's tenant comes from here, never from the URL. */
    public function portalTenant(): ?Tenant;

    /**
     * Mint a portal token. Satisfied by Sanctum's HasApiTokens.
     *
     * @param array<int, string> $abilities
     * @return NewAccessToken
     */
    public function createToken(string $name, array $abilities = ['*'], ?\DateTimeInterface $expiresAt = null);
}
