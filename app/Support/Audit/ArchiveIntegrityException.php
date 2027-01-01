<?php

declare(strict_types=1);

namespace App\Support\Audit;

use RuntimeException;

/**
 * An archive file does not hold what its manifest says it holds.
 *
 * Thrown before anything is deleted on the way out, and before anything is shown on the way back
 * in. An activity log nobody can trust is worse than one nobody can read: it would let a tampered
 * file be quoted as the record.
 */
final class ArchiveIntegrityException extends RuntimeException {}
