# Activity log retention

Every change an academy's staff make, and every time we look at their data, is recorded in the
activity log. It is append-only: the application's database account holds no UPDATE or DELETE
grant on the table (SL-SEC-004 §12), and the model refuses both. A correction is a new entry
describing the correction, never an edit of the original.

Which leaves one question: a table that only ever grows. **Twenty-four months stay live and
queryable; everything older is written to a file and taken off the table** (SL-905).

Nothing is ever discarded. An entry is in the table or in an archive, and never in neither.

## How a month is archived

`platform:audit-archive` runs on the first of each month at 04:00, after the night's backup.

1. Work out the cutoff: the start of the month 24 months ago. Anchored to the start of a month,
   so the boundary cannot creep by a day each run and leave a month half on the table and half in
   a file.
2. For each month entirely older than that, and which actually has entries, write one gzipped
   NDJSON file — `audit-2024-03.ndjson.gz`, one entry per line, exactly as stored.
3. **Read the file back** and check it holds the entries it was written from.
4. Only then delete those rows, and record the month in `manifest.json` with its row count, its
   id range and the file's SHA-256.

Write, verify, delete — in that order, because the table stops being the second copy the moment
step 4 runs. A failure anywhere leaves the rows live: the worst case is a month that stays
queryable longer than the policy says, which is a thing you can fix tomorrow.

```bash
php artisan platform:audit-archive --dry-run     # what would go, writing nothing
php artisan platform:audit-archive --months=36   # a different window, just this once
```

`platform:verify` carries an **Activity log** row that warns when something is still live past
the window — the symptom of an archiver that quietly stopped is a table that only grows.

## Retrieval

```bash
php artisan platform:audit-read                           # what has been archived
php artisan platform:audit-read 2024-03                   # that month
php artisan platform:audit-read 2024-03 --tenant=12 --module=people
php artisan platform:audit-read 2024-03 --json            # the entries as stored
```

Reading checks the file against the SHA-256 recorded when it was written, and **refuses a file
that has changed since**. The only reason to read this is to be told what happened; an archive
nobody can trust is worse than one nobody can read, because it can be quoted as the record.

Archives are never restored into the live table. The table is where activity is queried, the
archive is where it is kept, and re-inserting would put the same entry in two places with two
different ids.

## Settings

| Variable | Default | What it does |
| --- | --- | --- |
| `AUDIT_RETENTION_MONTHS` | `24` | How long entries stay live |
| `AUDIT_ARCHIVE_PATH` | `storage/audit-archive` | Where the files are written |
| `AUDIT_ARCHIVE_CONNECTION` | *(the default connection)* | The connection the archiver deletes through |

### Why there is a separate connection

Archival is the one operation in the system that removes activity. Giving the whole application
the DELETE grant to make it possible would undo what makes the log worth keeping, so the grant
belongs to a separately credentialled account that only this job uses:

```sql
CREATE USER 'tutorium_archive'@'%' IDENTIFIED BY '…';
GRANT SELECT, DELETE ON `tutorium`.`audit_logs` TO 'tutorium_archive'@'%';
```

Then point `AUDIT_ARCHIVE_CONNECTION` at a connection using those credentials. Left unset, the
archiver deletes through the default connection — which is right for development, for CI, and for
a self-hosted install running a single database account.

If the grant is missing, the delete fails *after* the file is written and verified: the month is
safely on disk and the rows are still live. Nothing is lost, and the next run picks it up.

## In a backup

The archive directory is outside the database, so a database backup does not contain it. In the
Portainer stack it is its own volume, copied off the machine by the same script that takes the
nightly backups. A restore that brings back the database without the archives brings back only
the last 24 months.
