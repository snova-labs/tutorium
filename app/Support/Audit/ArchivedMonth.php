<?php

declare(strict_types=1);

namespace App\Support\Audit;

/**
 * One month of activity, written out and taken off the live table.
 */
final readonly class ArchivedMonth
{
    public function __construct(
        public string $month,
        public string $file,
        public int $rows,
        public ?int $firstId,
        public ?int $lastId,
        public string $sha256,
        public bool $removed,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'month' => $this->month,
            'file' => $this->file,
            'rows' => $this->rows,
            'first_id' => $this->firstId,
            'last_id' => $this->lastId,
            'sha256' => $this->sha256,
            'removed' => $this->removed,
        ];
    }
}
