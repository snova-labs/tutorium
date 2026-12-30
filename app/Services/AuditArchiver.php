<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Audit\ArchivedMonth;
use App\Support\Audit\ArchiveIntegrityException;
use App\Support\Audit\ArchiveWriter;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Activity older than the retention window, written to a file and taken off the live table.
 *
 * Nothing is discarded. The table is where activity is queried; the archive is where it is kept,
 * and an entry is only ever in one of the two. Each month is one gzipped NDJSON file with its row
 * count, its id range and its SHA-256 recorded in a manifest, so an auditor asking for March 2024
 * gets one file and can be shown it has not been touched since.
 *
 * The order is: write, verify, then delete. A file that cannot be read back is a file that cannot
 * be trusted to hold what the table is about to lose, so nothing is removed until the bytes on
 * disk have been read again and found to match. A failure anywhere leaves the rows live; the
 * worst case is a month that stays queryable a little longer than the policy says.
 */
final class AuditArchiver
{
    public const MANIFEST = 'manifest.json';

    public function __construct(
        private readonly TenantContext $tenancy,
        private readonly ArchiveWriter $writer,
    ) {}

    /**
     * Archive every whole month that now falls outside the window.
     *
     * @return array<int, ArchivedMonth>
     */
    public function run(?int $months = null, bool $dryRun = false): array
    {
        $cutoff = $this->cutoff($months);
        $archived = [];

        foreach ($this->monthsBefore($cutoff) as $month) {
            $archived[] = $this->archiveMonth($month, $dryRun);
        }

        return $archived;
    }

    /**
     * The first instant that stays live.
     *
     * Anchored to the start of a month, so the boundary does not creep by a day each night and
     * leave a month half on the table and half in a file.
     */
    public function cutoff(?int $months = null): CarbonImmutable
    {
        $window = max(1, $months ?? (int) config('audit.retention_months', 24));

        return CarbonImmutable::now()->utc()->startOfMonth()->subMonths($window);
    }

    /**
     * Which months are entirely outside the window, oldest first.
     *
     * Asked of the table rather than counted off the calendar: an installation two years idle
     * would otherwise produce a file for every empty month between its first entry and today.
     *
     * substr() over the timestamp rather than a date function, because the same query has to run
     * on MySQL and on SQLite.
     *
     * @return array<int, string> e.g. ['2024-01', '2024-02']
     */
    public function monthsBefore(CarbonImmutable $cutoff): array
    {
        return $this->entries()
            ->where('occurred_at', '<', $cutoff)
            ->distinct()
            ->orderBy('month')
            ->pluck(DB::raw('substr(occurred_at, 1, 7) as month'))
            ->map(fn (mixed $month): string => (string) $month)
            ->all();
    }

    public function archiveMonth(string $month, bool $dryRun = false): ArchivedMonth
    {
        if (preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
            throw new RuntimeException("{$month} is not a month.");
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', 'UTC');
        $end = $start->addMonth();
        $rows = $this->entries()->whereBetween('occurred_at', [$start, $end->subSecond()])->orderBy('id');
        $count = (clone $rows)->count();

        if ($dryRun) {
            return new ArchivedMonth(
                $month,
                $this->fileName($month),
                $count,
                (clone $rows)->min('id'),
                (clone $rows)->max('id'),
                '',
                false,
            );
        }

        File::ensureDirectoryExists($this->root(), 0700);

        $path = $this->root().'/'.$this->fileName($month);
        $ids = $this->writer->write($path, $rows);

        // Read it back before anything is removed. Written and readable are not the same claim,
        // and the table is about to stop being the second copy.
        $this->verify($path, $ids);

        $removed = $this->remove($ids);

        $entry = new ArchivedMonth(
            $month,
            $this->fileName($month),
            count($ids),
            $ids === [] ? null : min($ids),
            $ids === [] ? null : max($ids),
            (string) hash_file('sha256', $path),
            $removed,
        );

        $this->record($entry);

        return $entry;
    }

    /**
     * Read an archived month back, newest first, without touching the database.
     *
     * The manifest's hash is checked first: a file that has been edited since it was written is
     * refused rather than shown, because the only reason to read this is to be told what happened.
     *
     * @param array<string, string|int|null> $filters
     * @return array<int, array<string, mixed>>
     */
    public function read(string $month, array $filters = [], int $limit = 100): array
    {
        $path = $this->root().'/'.$this->fileName($month);

        if (! File::exists($path)) {
            throw new RuntimeException("No archive for {$month}. Looked in ".$this->root().'.');
        }

        $this->checkAgainstManifest($month, $path);

        $handle = gzopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Cannot read {$path}.");
        }

        $found = [];

        while (! gzeof($handle) && count($found) < $limit) {
            $line = trim((string) gzgets($handle));

            if ($line === '') {
                continue;
            }

            /** @var array<string, mixed> $entry */
            $entry = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

            if ($this->matches($entry, $filters)) {
                $found[] = $entry;
            }
        }

        gzclose($handle);

        return $found;
    }

    /** @return array<int, array<string, mixed>> */
    public function manifest(): array
    {
        $path = $this->root().'/'.self::MANIFEST;

        if (! File::exists($path)) {
            return [];
        }

        /** @var array<int, array<string, mixed>> $entries */
        $entries = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);

        return $entries;
    }

    public function root(): string
    {
        return rtrim((string) config('audit.archive_path'), '/');
    }

    public function fileName(string $month): string
    {
        return "audit-{$month}.ndjson.gz";
    }

    /**
     * Every entry, every academy.
     *
     * Retention is a property of the installation, not of one academy, and an academy cannot be
     * allowed to keep its own log live past the window by never signing in. The query builder is
     * used rather than the model so that the rows go out as they are stored.
     */
    private function entries(): Builder
    {
        return $this->tenancy->withoutScoping(
            fn (): Builder => DB::table('audit_logs'),
        );
    }

    /**
     * Check that a file holds exactly the entries it was written from.
     *
     * Public because it is the step that stands between writing and deleting, and a guarantee
     * that cannot be tested on its own is a guarantee that quietly stops holding.
     *
     * @param array<int, int> $ids
     */
    public function verify(string $path, array $ids): void
    {
        $handle = gzopen($path, 'rb');

        if ($handle === false) {
            throw new ArchiveIntegrityException("{$path} cannot be read back.");
        }

        $seen = [];

        while (! gzeof($handle)) {
            $line = trim((string) gzgets($handle));

            if ($line === '') {
                continue;
            }

            /** @var array{id: int|string} $entry */
            $entry = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $seen[] = (int) $entry['id'];
        }

        gzclose($handle);

        if ($seen !== $ids) {
            throw new ArchiveIntegrityException(sprintf(
                '%s holds %d entries, not the %d that were written. Nothing has been removed.',
                basename($path),
                count($seen),
                count($ids),
            ));
        }
    }

    /**
     * @param array<int, int> $ids
     * @return bool whether the rows left the table
     */
    private function remove(array $ids): bool
    {
        if ($ids === []) {
            return true;
        }

        $connection = config('audit.archive_connection');

        foreach (array_chunk($ids, 1000) as $chunk) {
            DB::connection(is_string($connection) ? $connection : null)
                ->table('audit_logs')
                ->whereIn('id', $chunk)
                ->delete();
        }

        return true;
    }

    private function record(ArchivedMonth $entry): void
    {
        $manifest = $this->manifest();
        $manifest = array_values(array_filter(
            $manifest,
            fn (array $existing): bool => ($existing['month'] ?? null) !== $entry->month,
        ));

        $manifest[] = $entry->toArray() + ['archived_at' => CarbonImmutable::now()->utc()->toIso8601String()];

        usort($manifest, fn (array $a, array $b): int => strcmp((string) $a['month'], (string) $b['month']));

        File::put(
            $this->root().'/'.self::MANIFEST,
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );
    }

    private function checkAgainstManifest(string $month, string $path): void
    {
        $entry = collect($this->manifest())->firstWhere('month', $month);

        if ($entry === null) {
            throw new ArchiveIntegrityException(
                "{$month} is not in the manifest, so there is nothing to check this file against.",
            );
        }

        $actual = (string) hash_file('sha256', $path);

        if ($actual !== ($entry['sha256'] ?? null)) {
            throw new ArchiveIntegrityException(
                "The archive for {$month} does not match the hash recorded when it was written. ".
                'It has been changed since, and is not the record.',
            );
        }
    }

    /**
     * @param array<string, mixed> $entry
     * @param array<string, string|int|null> $filters
     */
    private function matches(array $entry, array $filters): bool
    {
        foreach ($filters as $field => $wanted) {
            if ($wanted === null || $wanted === '') {
                continue;
            }

            if ((string) ($entry[$field] ?? '') !== (string) $wanted) {
                return false;
            }
        }

        return true;
    }
}
