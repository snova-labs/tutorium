# The nightly run at thirty academies

Thirty academies of five hundred learners each, metered and reported on inside the nightly window
(SL-904). This page is how to measure that, and what it measured.

```bash
php artisan platform:load-test                      # 30 academies, 500 learners each
php artisan platform:load-test --tenants=5 --learners=100
php artisan platform:load-test --reports=1          # meter all, report on one
php artisan platform:load-test --keep               # leave the academies behind
```

It builds the academies, measures, and removes them again — rows *and* the PDFs, which come to about
350 MB for a full run and would otherwise leave the box a little fuller each time. The academies it
makes are named `Load Test NN` with slugs `load-test-NN-…`, and the teardown matches on that prefix:
it never deletes anything it did not create. Run it on staging, not on an installation with customers —
building fifteen thousand learners takes real write throughput, and the report run writes fifteen
thousand PDFs.

## The window

| Time | Job |
| --- | --- |
| 00:30 | Cancellations |
| 01:30 | Backup |
| **02:00** | **Usage snapshots** — the metering run |
| 03:00 | Restore drill (Sundays) |
| 04:00 | Activity log archival (first of the month) |
| 08:00 | Trial reminders |

Metering has an hour before the restore drill. Reports are not scheduled at all — staff queue them
when a period closes — but the run they queue has to fit beside the rest of the night, so it is
measured against the six hours from 02:00 to the morning's first job.

## What it measures

**Metering** is one pass over the academies: three queries each, no matter how many learners they
hold, because the learner count is one aggregate query rather than a row per learner. Measured:
**39 academies and 15,239 learners in 0.5 s**, 15 ms each. This was never going to be the problem,
and measuring it says so rather than assuming it. (The academy count exceeds `--tenants` because
metering covers every active academy on the installation, which on a staging box includes whatever
else is there.)

**Reports** are one job per learner, and that is where the night is spent. The full run, measured on
a four-core container with MySQL on the same box:

| | |
| --- | --- |
| **15,000 reports in 34 m 20 s** | one process, nothing else running |
| 137 ms each | 435,604 queries, 29 per report |
| ~90% of that | rendering the PDF and writing it to storage |
| 57 s | to build the fixture first, which is not part of the timing |

So the answer to the acceptance criterion is **yes, with room**: the run takes about a tenth of the
window on a *single* worker, and a real night runs as many workers as are configured. Treat the
per-report figure as the one to watch — the total is that multiplied by the learners and divided by
the workers.

A warm process in isolation does a report in about 100 ms; 137 ms is the sustained figure across
thirty academies with the tables filling up as it goes, and that is the one worth quoting.

## What the measurement changed

The first run showed **42 queries per report, 13 of them exact repeats** — the attendance register
read twice, the grade book read twice, the assessment list read three times. The cause was
`ReportService::generate()` asking `ReportDataBuilder` for the period's figures once to decide
whether the period was fit to report on, and then again to write the report.

Both now share one `PeriodFigures`, read once. That is 29 queries per report in the full run, and on
a fifteen-thousand-report night about 135,000 fewer queries — the heaviest ones, since each
attendance read covers every mark in the period.

It barely moved the clock, and that is the more useful finding: **the cost of a report is the PDF,
not the database.** Anything that makes a report run faster has to make rendering faster or run
more workers; shaving queries will not do it. The queries were still worth fixing — they are load
on a database every other request shares — but nobody should expect the wall clock to notice.

`ReportRunCostTest` pins the per-report count so the duplication cannot come back. It asserts
counts rather than timings on purpose: a timing in CI is a fact about whichever runner picked up
the job.

## When it does not fit

The verdict column says `fits`, `TIGHT` or `OVER`. If a run comes back tight or over:

- **More workers first.** The work divides cleanly — one job per learner, no shared state.
- **The PDF renderer is 90% of it.** That is where a real improvement lives.
- **Check the per-report query count.** If it has grown past 29, something in the report path is
  asking twice again; `ReportRunCostTest` should have caught it, so find out why it did not.
- **The metering row should stay near zero.** If it has grown with the learner count, something in
  `MeteringService` has started reading a row per learner instead of an aggregate.
