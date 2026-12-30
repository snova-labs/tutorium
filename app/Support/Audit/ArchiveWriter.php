<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Database\Query\Builder;
use RuntimeException;

/**
 * Writes a month of activity out as gzipped NDJSON.
 *
 * Its own class, and injected, for the same reason BackupService takes a dumper: the archiver's
 * central promise is that nothing leaves the table until the bytes on disk have been read back
 * and found to match, and a promise about what happens when writing goes wrong can only be
 * tested by a writer that goes wrong.
 */
class ArchiveWriter
{
    /**
     * @return array<int, int> the ids written, in the order they were written
     */
    public function write(string $path, Builder $rows): array
    {
        $handle = gzopen($path, 'wb6');

        if ($handle === false) {
            throw new RuntimeException("Cannot write {$path}.");
        }

        $ids = [];

        // Chunked: a month of a busy installation is not something to hold in memory.
        $rows->orderBy('id')->chunk(1000, function ($chunk) use ($handle, &$ids): void {
            foreach ($chunk as $row) {
                $ids[] = (int) $row->id;
                gzwrite($handle, json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n");
            }
        });

        gzclose($handle);

        return $ids;
    }
}
