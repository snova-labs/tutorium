<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ErrorEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One distinct fault, with a count of how often it has happened (SL-414).
 *
 * Platform-wide and deliberately outside tenant scoping: a fault belongs to the release, not to
 * an academy, and the one that matters most is usually the one hitting several at once.
 *
 * @property string $fingerprint
 * @property string $kind
 * @property string $exception
 * @property string $message
 * @property string|null $file
 * @property int|null $line
 * @property string|null $origin
 * @property int|null $tenant_id
 * @property int $occurrences
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $alerted_at
 * @property int $alerts_sent
 * @property CarbonImmutable|null $resolved_at
 */
final class ErrorEvent extends Model
{
    /** @use HasFactory<ErrorEventFactory> */
    use HasFactory;

    public const EXCEPTION = 'exception';

    public const FAILED_JOB = 'failed_job';

    protected $fillable = [
        'fingerprint', 'kind', 'exception', 'message', 'file', 'line', 'origin', 'tenant_id',
        'occurrences', 'first_seen_at', 'last_seen_at', 'alerted_at', 'alerts_sent', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'line' => 'integer',
            'tenant_id' => 'integer',
            'occurrences' => 'integer',
            'alerts_sent' => 'integer',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'alerted_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
