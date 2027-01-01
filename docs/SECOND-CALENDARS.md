# A second calendar beside the Gregorian one

SL-511. An academy in Kathmandu writes **17 Poush 2083** on a letter home and **1 January 2027**
on an invoice, and both are the same day. This setting adds the first reading next to the second
wherever a person reads a date.

## What it does and does not change

Nothing about how dates are stored, sent or compared changes. Every date in the database is a
Gregorian local date or a UTC instant, the API sends ISO-8601 throughout, exports and invoices are
unaffected, and a client that ignores the new field is still correct. The second calendar is a
**reading, added beside** — never a replacement.

That matters beyond tidiness: a report is forwarded to people who did not choose the academy's
setting, and an accountant reconciling an invoice needs the date the bank statement uses.

## Choosing one

Settings → Dates → *A second calendar beside the Gregorian one*. The key is `locale.calendar`,
resolved through the usual scope chain, and it defaults to `gregorian` — one calendar, nothing
added.

| Choice | Reads as | How it is converted |
| --- | --- | --- |
| `gregorian` | Gregorian only | — |
| `bikram_sambat` | 17 Poush 2083 | A published table, `config/bikram-sambat.php` |
| `hijri` | 22 Rajab 1448 | ICU, tabular (civil) Islamic calendar |
| `jalali` | 11 Dey 1405 | ICU, Persian calendar |
| `buddhist_era` | 1 January 2570 | ICU, Buddhist era |

## Where it appears

- **The API** — every period object carries a `second_calendar` block beside the canonical fields.
  The block is absent, not null, when the academy reads Gregorian only.
- **The staff client** — under the period on the grade book and the reports screen.
- **A report PDF** — under the course and batch in the header, frozen into the snapshot when the
  report is written. An academy that later switches calendars does not thereby rewrite a report a
  parent has already read.

The phrase itself ("17 Poush 2083 to 17 Magh 2083 (Bikram Sambat)") is built once, in
`PeriodBoundary::secondCalendarSpan()`, and every reader prints that string. A parent comparing the
letter with the screen is comparing two renderings of one sentence, so only one place may word it.

It is attached in `PeriodService::boundary()`, the single place a `PeriodBoundary` is constructed.
Leaving it to each endpoint would mean every new one had to remember, and the one that forgot would
show a Nepali academy a date its parents do not read.

## Why Bikram Sambat needs a table

The Bikram Sambat year does not follow a rule. Month lengths vary from year to year and are fixed
by published almanac, so the only correct conversion is a lookup. `config/bikram-sambat.php` holds
month lengths for **1975–2100 BS**, which is **13 April 1918 – 12 April 2044**; the file names its
source and the anchors it was checked against.

A date outside that range is **refused rather than guessed**: `BikramSambat::convert()` throws
`OutsideCalendarRange`. The formatter catches it and returns nothing, so a screen showing a date far
in the future shows it with no second reading rather than failing to render. When 2044 approaches,
extend the table — do not compute it.

The other three calendars come from ICU (`ext-intl`) and need no table. Hijri uses the **tabular
(civil)** calendar, which is arithmetic and so gives the same answer everywhere; the observational
calendar depends on where the moon was actually sighted, and an academy's records should not differ
by observer.

## A note on timezones

What is converted is a day in a calendar, not a moment. A local midnight in Kathmandu is 18:15 UTC
the day before, and counting days from a UTC epoch to that instant lands a day early. Both
converters re-read the date as a calendar day in UTC first, so the same day reads the same wherever
the server happens to be.
