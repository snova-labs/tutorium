<?php

declare(strict_types=1);

return [

    /*
    | How long activity stays queryable in the live table (SL-905). Entries older than this are
    | written to an archive file and removed from the table; nothing is ever discarded.
    |
    | Whole months only: a month is archived once it is entirely older than the window, so one
    | month is one file and no file is ever written twice.
    */
    'retention_months' => env('AUDIT_RETENTION_MONTHS', 24),

    /*
    | Where the archives are written: one gzipped NDJSON file per month, each with a manifest
    | entry recording its row count, its id range and its SHA-256. In the Portainer stack this is
    | its own volume, copied off the machine by the same script that takes the backups.
    */
    'archive_path' => env('AUDIT_ARCHIVE_PATH', storage_path('audit-archive')),

    /*
    | The database connection the archiver deletes through.
    |
    | The application's own account holds no DELETE grant on `audit_logs` (SL-SEC-004 §12), which
    | is what makes the log append-only in the first place. Archival is the one operation that
    | must remove rows, so it is given a separately credentialled connection rather than the whole
    | application being trusted with the grant. Unset, it uses the default connection — which is
    | right for development, for CI, and for a self-hosted install running one database account.
    */
    'archive_connection' => env('AUDIT_ARCHIVE_CONNECTION'),

];
