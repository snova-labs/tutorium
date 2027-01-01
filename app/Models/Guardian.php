<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RecipientType;
use App\Support\Audit\Auditable;
use App\Support\Portal\PortalSubject;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\GuardianFactory;
use Illuminate\Auth\Authenticatable as AuthenticatableTrait;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

/**
 * A parent, guardian or sponsor — a first-class person, not a set of columns on a learner.
 *
 * The many-to-many is the point: one parent with three children here is one record receiving
 * three reports, not three copies of the same person whose email must be corrected three times.
 */
final class Guardian extends Model implements Authenticatable, PortalSubject
{
    /** @use HasFactory<GuardianFactory> */
    use Auditable, AuthenticatableTrait, BelongsToTenant, HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'tenant_id', 'name', 'relation_type_id', 'email', 'secondary_email',
        'phone', 'preferred_channel', 'locale', 'timezone',
    ];

    /** @return BelongsTo<RelationType, $this> */
    public function relationType(): BelongsTo
    {
        return $this->belongsTo(RelationType::class);
    }

    /** @return BelongsToMany<Learner, $this> */
    public function learners(): BelongsToMany
    {
        return $this->belongsToMany(Learner::class, 'guardian_learner')
            ->withPivot(['is_primary', 'receives_reports'])
            ->withTimestamps();
    }

    /** Where a report actually goes. */
    public function deliveryAddress(): ?string
    {
        return $this->email ?: $this->secondary_email;
    }

    /** Where a sign-in code goes: the same address a report would. */
    public function routeNotificationForMail(): ?string
    {
        return $this->deliveryAddress();
    }

    /**
     * There is no password here, and that is the design.
     *
     * A portal sign-in is a code sent to the address the academy already holds: possession of the
     * inbox is the whole credential. Nothing in this application authenticates these records by
     * password, so the contract's password accessors are never reached.
     */
    public function getAuthPassword(): string
    {
        return '';
    }

    public function portalEmail(): ?string
    {
        return $this->deliveryAddress();
    }

    public function portalName(): string
    {
        return $this->name;
    }

    /**
     * Every learner they are linked to — not only the ones they are sent reports about.
     *
     * `receives_reports` says where the post goes, which is a different question from who this
     * child's guardian is. A guardian who asked not to be emailed has not asked to be shut out.
     *
     * @return Collection<int, Learner>
     */
    public function portalLearners(): Collection
    {
        return $this->learners()->orderBy('sort_name')->get();
    }

    public function portalTenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function portalKind(): RecipientType
    {
        return RecipientType::Guardian;
    }

    public function auditModule(): string
    {
        return 'People';
    }
}
