# Tutorium — Portfolio Write-Up

*A multi-tenant cohort management platform for tutoring centres, language schools and training institutes.*

Everything below is drawn from the repository itself (`snova-labs/tutorium`), so the numbers and
claims are checkable. Use whichever sections fit your site; the later ones are deliberately
reusable as-is.

---

## 1. The one-liner (hero / card text)

> **Tutorium** — a multi-tenant SaaS platform that runs the whole operational life of a tutoring
> centre: enrolment, timetabling, attendance, grading, PDF progress reports to guardians, and
> subscription billing. Laravel 13 API + Next.js 16 staff client, ~57k lines, 194 commits,
> deployed on a self-managed ARM server behind Cloudflare Tunnel.

**Alternative, shorter:**

> A multi-tenant cohort-management SaaS for tutoring centres and language schools — API-first
> Laravel backend, Next.js staff client, structurally enforced tenant isolation, and a one-command
> self-hosted deployment.

---

## 2. Short blurb (project card, 60–90 words)

Tutorium is a cohort management platform built for tutoring centres, language schools and
training institutes — the kind of business that runs on spreadsheets until it can't. It handles
the whole chain: learners and guardians, courses and batches, timetables and session generation
across timezones, attendance registers built for a phone in a classroom, a grade book that speaks
six different marking schemes, generated PDF progress reports emailed to guardians, and
usage-metered subscription billing. Multi-tenant by design, with tenant isolation enforced by the
test suite rather than by convention.

---

## 3. Full case study (long-form project page)

### The problem

Tutoring centres, language schools and skills institutes sit in a gap. Full school information
systems (SIS) are built around a single institution with year groups and permanent class
registers. These businesses instead run **cohorts**: a batch of learners starts a course on a date,
meets on a weekly timetable, is assessed, gets a progress report at the end of each period, and
then dissolves. They often run several branches, under more than one brand, in more than one
timezone, and they charge per active learner. Most end up on a pile of spreadsheets plus WhatsApp.

Tutorium models that shape directly, and does it as a product rather than a bespoke build: one
codebase, many academies, each with its own vocabulary, grading conventions and report format.

### What it does

**Organisation and people**
- Tenants (academies) → brands → branches/locations → courses → batches, each a scoping level.
- A location carries the timezone and week structure that everything taught there is scheduled by,
  plus its closure days (holidays), which session generation skips.
- Learners with duplicate detection on entry, guardians with per-guardian "receives reports" flags,
  and spreadsheet import with a dry-run preview, a rejects file and an explicit commit step.
- Enrolment is a lifecycle, not a boolean: configurable statuses, status history, transfers between
  batches that close the old enrolment while keeping its attendance and grades. Nothing is deleted —
  the record that someone attended for six weeks is what the reports were built on.

**Teaching**
- Weekly timetable slots per batch, then bulk session generation over a date range — idempotent,
  closure-aware, and reporting which days it skipped and why.
- Sessions can be cancelled with a reason that stays on the record, or rescheduled.
- An attendance register designed for the actual moment of use: one large (44px+) button per status,
  minutes-late capture, "mark the rest present", one save per class, unsaved-changes guard.
- A grade book with six marking strategies behind one interface — percentage, points, letter, level,
  pass/fail and rubric — each validating and rendering a mark in its own terms, with weighted
  period averages per assessment type.
- Period-end teacher notes, one box per learner, with per-note control over whether it reaches the report.

**Reporting**
- A readiness pass first: who is ready, who has gaps, who has nobody to send to.
- Queued PDF generation (swappable renderer: pure-PHP for low memory, headless Chrome for modern CSS),
  emailed to the right guardians, with a delivery state machine and retry for failures and bounces.
- Report templates decide which sections a report carries and in what print order, resolved
  narrowest-match-first (course template beats brand, beats account default).
- **Reports are snapshots.** A sent report keeps the sections and data it was sent with, so editing a
  template never rewrites what a guardian has already read.

**Commercial**
- Self-serve signup where nothing is created until the emailed link is confirmed, free trials with
  reminders and expiry, and one-step trial conversion.
- Usage metering on a precise definition: an *active learner* is someone with at least one enrolment
  flagged billable, counted once however many classes they are in, billed on the **peak** daily
  count for the period. Archived and withdrawn learners cost nothing — "charging for archives only
  teaches people to delete the evidence their reports rest on."
- Plans, entitlements, per-tenant overrides, invoices, dunning, and a payment provider interface with
  Stripe, manual/invoice and fake implementations.

**Operations (the control plane)**
- A separate operator surface behind its own guard and its own door — not a tenant user with extra
  permissions. Tenant provisioning, suspend/reactivate/cancel/purge, data export, and time-boxed
  support impersonation that is logged and blocked from billing endpoints.
- Operator sign-in with emailed codes, optional TOTP authenticator and recovery codes.
- `php artisan platform:verify` — a self-diagnostic that checks the deployment's own health; nightly
  backups with a weekly automated restore drill; first-run provisioning that creates the first
  academy from environment variables so a fresh server needs no shell access.

### Architecture and the decisions behind it

**Shared-database, row-level tenancy (ADR-002).** One schema, a `tenant_id` on every tenant-owned
table, and a global Eloquent scope that filters every query. Two details make it safe rather than
hopeful:

1. **It fails closed.** With no tenant bound, a tenant-owned query returns *nothing*, not everything.
   "Failing open here is how multi-tenant products leak."
2. **Coverage is enforced by the build.** `TenantRegistryTest` reflects over every model: if a model
   uses the `BelongsToTenant` trait but isn't registered in `config/tenancy.php`, or is registered
   without the trait or the column, CI goes red. Isolation coverage stops depending on anyone
   remembering. The isolation suite runs as its own blocking CI job so a failure is unmistakable.

Cross-tenant work must say so out loud via `TenantContext::withoutScoping()`. Queued jobs carry a
tenant id and re-bind context; a job that can't resolve one fails loudly.

**A five-level settings resolver.** Settings resolve most-specific-first through
`batch → course → branch → brand → tenant → preset → system default`, and the resolver also reports
*which level answered*. That provenance is surfaced in the UI as a chip — grey for inherited, amber
for set at this level, with the origin also given in words so it never depends on colour alone.
Reasoning: "inherited configuration that cannot be traced is worse than no configuration at all."

**Time handled once.** UTC in storage, local at the edges, and exactly one class — `PeriodService` —
computes period boundaries. "August" always means August in the *batch's* timezone, never in UTC
and never in the viewer's zone. Sessions are displayed at the local time that was agreed, with the
zone named, never recomputed from UTC; a viewer in a different zone gets their own time added
underneath and labelled. The frontend tests run in a zone behind UTC so any date drifting through
UTC fails the build.

**Backend-for-frontend auth (ADR-004).** The browser never calls the API. Every page and form runs
on the Next.js server, which attaches the signed-in person's token from an **httpOnly** cookie, so
page script can't read it. A 401 routes to `/sign-out`, which revokes the token server-side. Edge
middleware checks only that a cookie exists; the API validates the token on every call. Sign-in is
rate-limited per address and per IP, with the real client address forwarded.

**White-labelled from the ground up.** Each academy sets its own terminology — what it calls
learners, batches, guardians, periods — and every label in the product, down to the navigation,
comes from that vocabulary. API field names stay canonical whatever an academy calls things.
Seven onboarding presets (kids tutoring South Asia, after-school North America, language school
Europe, language school Gulf, skills institute, corporate training, blank) seed terminology,
modules, grading conventions and identifier formats in one move.

Business identifiers (`STU-0001`, `RPT-00001`) come from a single `IdSequenceService` with
configurable prefix, separator, padding and scope — no format is hard-coded anywhere.

**The product name is not in the codebase.** Namespaces, table names and document IDs are neutral;
the public name lives in one config key and the language files, so a rename is a config change
rather than a refactor. The same switch flips `cloud` (entitlements from subscriptions) to
`self_hosted` (entitlements from a signed licence file).

**Cost-aware by policy (ADR-003).** Every part of the product can be exercised offline with no
cloud account: the Docker Compose stack bundles MySQL, Redis, a mail catcher and S3-compatible
object storage. If a feature can only be tested against a paid service, that is logged as a defect.

### Engineering practice

- **CI** runs five parallel jobs: format + static analysis (PHPStan/Larastan), the Next.js client
  (lint, typecheck, tests, build, `npm audit`), the blocking tenant-isolation suite, the full PHP
  suite plus a **migrate up → rollback → up** check (every migration must be reversible within a
  release, so a rollback never faces a schema it can't read), and dependency + full-history secret
  scanning (`composer audit`, gitleaks).
- **59 PHP test files / ~11.5k lines of tests** covering tenancy, auth and policies, billing and
  webhooks, grading normalisation, period maths, report snapshots and delivery, backup/restore
  drills and the deploy commands.
- **Immutable, build-time-released images.** Images are built once and tagged; promotion to
  production retags an image that already ran on staging, so production runs exactly the bytes that
  were tested. Rollback is promoting an older `sha-` tag.
- **A versioned specification set** (SL-PRD-000 … SL-PLN-008) generated from scripts rather than
  committed as drifting binaries, plus dated ADRs. PRs cite requirement IDs.
- **Documented non-negotiables** in the README — no hand-written tenant filters, no hard-coded
  identifier formats, no product or customer names in code, no real learner data in fixtures.

### Deployment

A single Portainer stack file drives staging and production on one Oracle Ampere A1 ARM server
(2 OCPU / 12 GB): a migrate container that runs `platform:deploy` and exits while the others wait on
it, then API, queue worker, scheduler, Next.js client, a Cloudflare Tunnel connector and (staging
only) a Mailpit inbox. Per-container memory limits sum to a measured ~250 MB idle for the whole
stack. Ingress is a per-stack choice between Cloudflare Tunnel (no open ports) and Nginx Proxy
Manager, switched by one environment variable.

### What I'd call out as the hard parts

1. **Making isolation structural.** Any multi-tenant app can add a `where`. Making the *build* refuse
   a model that isn't covered is what turns a convention into a guarantee.
2. **Timezones around cohorts.** A batch in one zone, a branch in another, staff in a third, and
   reports whose periods must not drop the last session of the month. Solved by one owner of period
   maths and a test suite that runs in a hostile zone.
3. **Six grading schemes, one grade book.** A cell that accepts a percentage, a letter, a CEFR level,
   pass/fail or a rubric score — validating in each scheme's own terms and surfacing the scheme's own
   error message — without the UI branching on scheme type.
4. **Reports that stay true.** Snapshotting sent reports so a later template change can't silently
   rewrite history a guardian has already read.
5. **Shipping it on one small ARM box.** Memory budgets per container, a PDF renderer you can
   downgrade to pure PHP to save ~700 MB, and backups with a restore drill that actually runs.

---

## 4. Tech stack (for a stack strip or table)

| Layer | Technology |
|---|---|
| API / domain | PHP 8.3, Laravel 13, Eloquent, Sanctum (token auth), Livewire 4 |
| Admin panel | Filament 5 (administration surface alongside the staff client) |
| Staff client | Next.js 16 (App Router), React 19, TypeScript 5, Tailwind CSS 4, shadcn/ui + Radix, Zod |
| Database | MySQL 8.4, 26 ordered migrations, reversibility enforced in CI |
| Async | Laravel queues + scheduler (report generation and delivery, exports, metering snapshots) |
| Documents | DomPDF / headless Chrome behind a `PdfRenderer` interface; `maatwebsite/excel` for import/export |
| Payments | Stripe, plus manual/invoice and fake providers behind a `PaymentProvider` interface |
| Mail | SMTP and n8n providers behind a `MailProvider` interface; Mailpit in dev/staging |
| Storage | S3-compatible object storage via Flysystem (MinIO locally) |
| Access control | spatie/laravel-permission, a declared permission catalogue, policies, separate operator guard, TOTP |
| Quality | PHPUnit 12, Vitest + Testing Library, PHPStan/Larastan, Laravel Pint, ESLint, gitleaks, composer/npm audit |
| Infra | Docker Compose (dev), Portainer stacks (staging/prod), GHCR images, Cloudflare Tunnel, GitHub Actions |

---

## 5. Numbers (stat strip)

| Metric | Value |
|---|---|
| Lines of application PHP | ~28,500 |
| Lines of tests (PHP) | ~11,500 across 59 test files |
| Lines of TypeScript/React | ~11,700 across 147 files |
| Migrations | 26 (reversibility verified in CI) |
| Eloquent models | 63 |
| API endpoints | ~100, versioned `/api/v1` from the first route |
| Services / domain classes | 42 services + 73 support classes |
| Commits | 194 |
| CI jobs per push | 5, one of them a blocking tenant-isolation gate |
| Idle memory, full production stack | ~250 MB |

*(Adjust these if the repo has moved on — they were taken from the state of `main` at the time of writing.)*

---

## 6. Feature bullets (if you want a plain list)

- Multi-tenant SaaS with brands, branches and per-location timezones
- Courses, batches, weekly timetables and idempotent, closure-aware session generation
- Learner and guardian records, duplicate detection, spreadsheet import with preview and rejects
- Enrolment lifecycle: configurable statuses, history, transfers that preserve attendance and grades
- Mobile-first attendance register with policy provenance and bulk marking
- Grade book with six marking schemes, rubrics and weighted period averages
- Period-end teacher notes with per-note report visibility
- PDF progress reports: readiness checks, queued generation, guardian delivery, retries, archive
- Report templates with narrowest-match resolution and immutable sent-report snapshots
- Per-academy terminology, vocabularies and seven industry presets
- Self-serve signup, trials with reminders and one-step conversion
- Usage metering on peak active learners, plans, entitlements, invoices and dunning
- Operator control plane: provisioning, lifecycle, export, audited support impersonation, TOTP
- Backups with an automated weekly restore drill, and a `platform:verify` self-diagnostic
- Cloud and self-hosted modes from the same codebase

---

## 7. Suggested page layout

1. **Hero** — name, the one-liner from §1, two buttons (case study / repo or demo).
2. **Stat strip** — four or five numbers from §5. Pick the ones that land: lines of tests, ~100
   endpoints, 5 CI gates, 250 MB idle.
3. **What it does** — three or four cards from the "What it does" groups in §3, one sentence each.
4. **Architecture** — a diagram (browser → Next.js BFF → Laravel API → MySQL/queue/storage) and the
   three decisions that are genuinely yours: fail-closed tenancy enforced by CI, the five-level
   settings resolver with visible provenance, and snapshotted reports.
5. **Hard parts** — §3's final list. This is the section technical readers actually read.
6. **Stack strip** — logos or the table from §4.
7. **Screenshots** — register on a phone, the grade book, a rendered report PDF, the provenance chip
   in a settings screen.

---

## 8. Things worth mentioning in an interview, not on the page

- Why shared-database tenancy over database-per-tenant, and what you'd change at what scale.
- The exact failure mode `TenantRegistryTest` prevents, and why a test is a better control than a
  code review rule.
- Why reports are snapshots, and what breaks if they aren't.
- How the peak-active-learner billing definition was chosen, and the three customer questions it
  pre-answers.
- The cost ceiling (one small ARM server) and the design choices it forced.

---

## 9. Honest caveats, so the page stays defensible

- The repository is the engineering skeleton plus the product code; framework scaffolding is layered
  in at install time rather than vendored, which is unusual and worth a sentence if anyone asks.
- The public product name lives in config by design, so "Tutorium" is the repository/deployment name.
- Some areas (guardian portal, learner portal) are planned API consumers, not built — the API is
  versioned from the first endpoint in anticipation of them. Say "designed for" rather than "has".
