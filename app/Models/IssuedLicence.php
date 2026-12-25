<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One licence we have issued to one customer (SL-503).
 *
 * Global rather than tenant-owned: a self-hosted customer usually has no tenant in this database.
 *
 * There is deliberately no revoked_at. A licence is verified offline, by arithmetic, on a machine
 * that may never speak to us again — so a revocation flag here would change nothing on the
 * customer's server and would read, to anyone looking at this console, like an enforcement that
 * does not exist. Licences end by expiring; that is the only lever the design actually has.
 *
 * @property string $licence_id
 * @property string $licensee
 * @property int|null $tenant_id
 * @property CarbonImmutable $issued_on
 * @property CarbonImmutable $expires_on
 * @property int|null $max_learners
 * @property array<string, mixed> $features
 * @property string|null $notes
 * @property string $envelope
 * @property string $public_key
 * @property int $issued_by_operator_id
 */
final class IssuedLicence extends Model
{
    protected $fillable = [
        'licence_id', 'licensee', 'tenant_id', 'issued_on', 'expires_on',
        'max_learners', 'features', 'notes', 'envelope', 'public_key', 'issued_by_operator_id',
    ];

    protected function casts(): array
    {
        return [
            'issued_on' => 'immutable_date',
            'expires_on' => 'immutable_date',
            'max_learners' => 'integer',
            'features' => 'array',
        ];
    }

    /** @return BelongsTo<Operator, $this> */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(Operator::class, 'issued_by_operator_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** The file name a customer should be sent, rather than everyone's being licence.json. */
    public function fileName(): string
    {
        return $this->licence_id.'.json';
    }

    /** @return array<string, mixed> */
    public function toSummary(): array
    {
        return [
            'id' => $this->licence_id,
            'licensee' => $this->licensee,
            'tenant_id' => $this->tenant_id,
            'issued_on' => $this->issued_on->toDateString(),
            'expires_on' => $this->expires_on->toDateString(),
            'max_learners' => $this->max_learners,
            'features' => $this->features,
            'notes' => $this->notes,
            'public_key' => $this->public_key,
            'issued_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
