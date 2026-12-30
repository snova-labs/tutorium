# Guardian and learner portal

A read-only place for the people an academy already sends reports to: a guardian, or an adult
learner nobody else is receiving reports for. They see attendance, marks and the reports that have
been sent, for the learners they are linked to, and nothing else.

Off until an academy turns it on. Switching it on hands every linked guardian a way in, which is a
decision about other people's children, so it is not a default.

## Signing in

There is no password. A guardian enters the email address the academy holds, and a six-digit code
is emailed to it; the code is good for ten minutes, five attempts, five codes an hour.

Asking for a code says the same thing whichever address is typed, so the form cannot be used to
find out whose address an academy holds.

One address can be linked at more than one academy — a parent with a child at each. Signing in
opens as many portals as there are links, and the browser holds one at a time: each token reaches
its own academy only, and the portal asks which before it shows anything.

Access is granted by linking, not by an account. A guardian with three children here is one
record; signing in mints no user, takes no seat, and appears in no team list. Removing the link
removes the access with it.

### Who gets a portal

| Person | Portal |
| --- | --- |
| A guardian linked to a learner | Yes, for every learner they are linked to |
| A learner with a guardian receiving their reports | No — the guardian has it |
| A learner nobody else receives reports for | Yes, their own |
| Anyone at an academy with the portal off | No |

The learner rule mirrors `ReportDeliveryService::recipientsFor()` exactly: whoever the report is
posted to is who the portal answers to. `receives_reports` governs the post, not the link, so a
guardian who has asked not to be emailed still sees their child here.

## What it shows

- **Attendance and marks** for the current period, from the same calculators the staff screens
  use. A parent and a teacher cannot be shown two different percentages.
- **The next few classes**, so "is there a lesson on Thursday" is answerable without ringing up.
- **Reports that have been sent**, as the PDF that was sent: rebuilt from the frozen snapshot, so
  a correction made last week does not change what a parent reads in a report they got in March.

A report appears only once a delivery of it has been sent. Generating a report is not publishing
it, and the portal is not where a family first sees one nobody has checked.

Internal notes never appear. Neither does anything about a learner the person is not linked to —
not even that the record exists: somebody else's child answers 404, not 403.

## Read-only by construction

`routes/portal.php` contains no write verb. A guardian cannot correct a mark or withdraw an
enrollment because there is no route through which to try, rather than because a check says no.

The staff API is a separate door with a separate guard, and that guard resolves staff accounts
only — a portal token presented to `/api/v1` is refused before any controller runs.

## Settings

| Key | Default | What it does |
| --- | --- | --- |
| `portal.enabled` | `false` | Whether the academy has a portal at all |
| `portal.shows_grades` | `true` | Whether marks are shown, or only attendance |

Both are under **Guardian and learner portal** in the academy's settings. Turning
`portal.shows_grades` off hides marks and leaves attendance: attendance is not a mark, and is
rarely the thing an academy is holding back.

## For operators

Nothing to deploy. The portal is part of the API (`/portal/v1`) and the staff client
(`/portal/...`), and does nothing at all until an academy switches it on.

A token lasts 24 hours. Signing out revokes that token only, so a guardian who signed in on a
borrowed phone can sign out of it without signing out of their own.
