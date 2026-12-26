# Cancelling a subscription

**Billing → Cancel your subscription** tells an academy what cancelling does to their data and on
which dates, before anything is confirmed. Reading the terms changes nothing.

## The three dates

| | |
|---|---|
| **Service ends** | the last day of the period already paid for. Everything works normally until then. |
| **Read-only from** | the day after. They can still sign in, read everything and take a copy. Nothing is deleted. |
| **Deleted on** | service end + `TenantLifecycleService::RETENTION_DAYS` (30). The academy and everything in it goes for good. |

## Why it is built this way

A cancellation screen is believed. If it quotes a date that nothing enforces, somebody plans
around that date and loses their data early, or keeps paying for an academy they thought had
closed. So two things are deliberate:

**One set of terms.** `CancellationTerms` is built once and returned by both `GET
billing/cancellation` (the preview) and `POST billing/cancel` (the confirmation), so the screen
that asks and the answer that comes back cannot quote different dates. A test asserts they match
field by field.

**The retention window is read from the code that enforces it.** The deletion date is
`RETENTION_DAYS` after the paid period, and `TenantLifecycleService::purge()` refuses to run
before that same date. One constant, so the promise and the deletion cannot drift apart.

## What makes the dates true

```bash
php artisan platform:cancellations   # scheduled daily at 00:30
```

Until this runs, a cancellation is only an intention: `cancel_at_period_end` is a flag. The sweep
finds the subscriptions whose paid period has run out and, for each, ends the subscription, puts
the academy into `cancelled` (read-only), and starts the retention clock that governs deletion.

The clock is anchored to **the end of the paid period, not to the moment the sweep runs**. A
nightly job that runs late must not quietly move a deletion date the customer has already been
given.

The sweep is idempotent — an already-ended subscription is skipped — so running it twice in a day
changes nothing.

## Undoing it

`POST billing/resume`, offered on the page, until the day service ends. The academy carries on
and nothing is scheduled for deletion. After the sweep has run, the subscription has ended and
this is refused: starting again is a new subscription.

## Confirming

The customer types the date their academy stops working. It is checked against the terms the page
was rendered with, so a tab left open for a week cannot confirm against dates that have moved.
