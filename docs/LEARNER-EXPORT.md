# Exporting the learner list

**Learners → Export** downloads what is on the screen: the same people, in the same order, in the
columns chosen. Not a separate report with its own idea of who should be in it.

## Why it cannot drift

Two things are shared rather than duplicated, because "the export matches the screen" is a promise
that quietly breaks otherwise — a filter added to the list and forgotten in the exporter hands an
academy a spreadsheet of people they did not ask for, and nothing says so.

| | |
|---|---|
| `LearnerIndexQuery` | one query behind the list and the file: every filter, and the batch scoping that is not a filter at all |
| `LearnerColumns` | one catalogue of columns, published with the list so the table, the chooser and the CSV all read it |

The catalogue reaches the interface as `web/src/lib/learner-columns.generated.json`:

```bash
php artisan platform:learner-columns          # write it
php artisan platform:learner-columns --check  # fail if it is out of date
```

A test fails when it is stale, and the client's own test fails when a published column has no way
to be drawn — so a column added on the server cannot appear in exports while missing from the
screen.

## Who may export

Looking at a learner and carrying the roll out of the building as a file are different things, and
the role catalogue already treats them that way: a **Teacher** has `learners.view` but not
`data.export`, so the list answers them and the file does not. The Export button is only shown to
whoever holds `data.export`.

Whoever does export gets exactly their own view of the list. Somebody scoped to their own batches
exports those learners and no others.

## The file

UTF-8 with a byte-order mark, so a spreadsheet opening it reads an accented name correctly rather
than as mojibake. Named `learners-YYYY-MM-DD.csv`. Written as it streams, in chunks, so the size
of an academy's roll does not decide whether the download works.
