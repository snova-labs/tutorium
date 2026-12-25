<?php

declare(strict_types=1);

namespace App\Support\Install;

use Illuminate\Support\Facades\File;

/**
 * What this install is running, and what it was running before.
 *
 * One small JSON file beside the uploads, written by `platform:upgrade` and read by nothing that
 * matters to a request. Its whole job is rollback: when an upgrade goes wrong at two in the
 * morning, the question is "which tag was I on?", and an answer that depends on the database
 * having survived is no answer at all (SL-OPS-007 §10).
 */
final class InstallState
{
    public function path(): string
    {
        return (string) (config('platform.install_state') ?: storage_path('app/install.json'));
    }

    /** @return array<string, mixed>|null */
    public function read(): ?array
    {
        $path = $this->path();

        if (! is_file($path)) {
            return null;
        }

        $state = json_decode((string) @file_get_contents($path), true);

        return is_array($state) ? $state : null;
    }

    /** The version this install came from, or null on a first install. */
    public function previousVersion(): ?string
    {
        $version = $this->read()['version'] ?? null;

        return is_string($version) && $version !== '' ? $version : null;
    }

    /**
     * Record a completed upgrade.
     *
     * `previous_version` is the tag to go back to, kept separately from the history so that a
     * rollback reads one field rather than walking a list.
     */
    public function record(string $version, ?string $previous, ?string $backup): void
    {
        $path = $this->path();
        File::ensureDirectoryExists(dirname($path));

        File::put($path, (string) json_encode([
            'version' => $version,
            'previous_version' => $previous,
            'backup' => $backup,
            'recorded_at' => now()->utc()->toIso8601String(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
