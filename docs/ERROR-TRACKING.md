# Knowing something is broken

A log file is a record nobody reads. Exceptions and failed jobs are recorded one row per
distinct fault, and the operators are told, so the first anybody hears of a broken release is
not a customer (SL-414).

## Where faults come from

| Source | Wired in |
| --- | --- |
| Any reported exception | `bootstrap/app.php`, beside the normal log |
| Any failed queue job | `AppServiceProvider`, on `Queue::failing` |

A failed job matters as much as an exception and is quieter: the work simply never happened —
a report never rendered, an invoice never raised — and nothing tells anybody. Both end up in
one list.

## One row per fault, not per occurrence

A fingerprint is the kind, the exception class, the file and the line (and, for a job, its
class). The **message is deliberately not part of it**: "No query results for model [Learner]
41" and the same for 42 are one bug, and keying on the message would file them as two and hide
how often it is really happening. The file is stored relative to the project root, so the same
fault does not open a new row on every deployment.

An occurrence bumps the count and the last-seen time. It also **clears a resolved mark**: the
fault came back, so it was not dealt with, whatever anybody ticked. A list that says otherwise
while the same fault is running is worse than no list.

## When somebody is told

The first sighting always alerts — a fault nobody has seen is the whole point. After that the
same fingerprint stays quiet for `ERROR_REPEAT_AFTER_MINUTES` (an hour by default), because a
broken endpoint under load would otherwise send a message per request and bury every other
alert, **including the next new fault, which is the one somebody needs to see**. When the window
opens again and the fault is still happening, it is said again: silence after one message would
read as resolved.

Rate limiting is per fingerprint, never global. A new fault is always heard immediately, however
loud an old one is.

Alerts go to every active operator by email, and are **not queued** — the queue is one of the
things that breaks, and an alert about a broken queue that waits in that queue is no alert.

## Nothing here may throw

All of this runs while something is already wrong. An error inside the error tracker would
replace the fault being reported with its own, and the original would be lost, which is worse
than no tracking at all. Every path is wrapped: if the database is what is broken, the failure
goes to the log and the original exception carries on being handled.

## What is not stored

An exception message is written for a developer and regularly carries somebody's data — an
email address in a validation failure, a token in a failed request. This table is read by
operators across every academy, so email addresses and anything long and tokenish are replaced
before the row is written. The academy is recorded by id alone, never by name.

## Reading it

```
php artisan platform:errors              # what is outstanding, most recent first
php artisan platform:errors --all        # including what somebody has marked resolved
php artisan platform:errors --resolve=12 # mark one dealt with
```

In the operator console: `GET operator/v1/errors` and `POST operator/v1/errors/{id}/resolve`.
The list says whether recording is on, because an empty list because nothing is wrong and an
empty list because nothing is being recorded look identical and mean opposite things.

`php artisan platform:verify` carries an **Error tracking** row. It warns, rather than fails,
when recording is off, when alerting is off, or when there is no active operator for an alert to
reach — none of those stop a release serving traffic, but all three mean a fault would go
unnoticed.

## Pointing it at something else

Set `ERROR_WEBHOOK_URL` and each newly-alerted fault is POSTed there as JSON. That is how an
install points at Sentry, Slack, Opsgenie or its own endpoint without this codebase choosing a
vendor or carrying an SDK. The timeout is three seconds: this runs inside a request that is
already failing, and a slow endpoint must not turn one broken response into a hanging one. A
webhook that is down is logged and otherwise ignored — the fault we were told about matters more
than the endpoint we could not reach.

## Settings

| Variable | Default | |
| --- | --- | --- |
| `ERROR_TRACKING` | `true` | Record at all |
| `ERROR_ALERTS` | `true` | Tell the operators. Recording continues either way |
| `ERROR_REPEAT_AFTER_MINUTES` | `60` | How long one fingerprint stays quiet after an alert |
| `ERROR_WEBHOOK_URL` | unset | POST each alerted fault here |

## Uptime

`/up` answers without touching anything, for a load balancer. `/ready` reports each dependency
and is what an uptime monitor should watch: a process that is running but cannot reach its
database is not serving anybody. Neither starts a session or binds an academy.

## What this is not

A working list, not an audit trail. Resolved faults are kept for
`ERROR_KEEP_RESOLVED_DAYS` and then are no longer interesting; the activity log is what keeps
history (see `docs/ACTIVITY-LOG.md`).
