<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Error tracking (SL-414)
    |--------------------------------------------------------------------------
    |
    | Exceptions and failed jobs are recorded one row per distinct fault and the
    | operators are told, so that nobody has to be reading a log file at the
    | moment a release breaks.
    |
    */

    // Record at all. Off in tests that are themselves about failures, and for anybody who
    // would rather ship their own reporting.
    'enabled' => (bool) env('ERROR_TRACKING', true),

    // Send the operators a message. Recording continues either way, so a quiet install still
    // has the list in the console.
    'alerts' => (bool) env('ERROR_ALERTS', true),

    // How long one fingerprint stays quiet after an alert. A broken endpoint under load would
    // otherwise send a message per request and bury the next new fault.
    'repeat_after_minutes' => (int) env('ERROR_REPEAT_AFTER_MINUTES', 60),

    // Optional: POST each newly-alerted fault here as JSON. This is how an install points at
    // Sentry, Slack, Opsgenie or its own endpoint without this codebase choosing a vendor or
    // carrying an SDK. Left unset, nothing is sent anywhere.
    'webhook' => env('ERROR_WEBHOOK_URL'),

    // How long a resolved fault stays in the table. They are a working list, not an audit
    // trail: the audit log is what keeps history (see docs/ACTIVITY-LOG.md).
    'keep_resolved_days' => (int) env('ERROR_KEEP_RESOLVED_DAYS', 30),
];
