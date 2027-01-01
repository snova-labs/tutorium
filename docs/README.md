# Documentation

The specification set is the contract for what gets built. Requirement IDs referenced in
pull requests point here.

| ID | Document | Covers |
|---|---|---|
| SL-PRD-000 | Product Vision & Business Requirements | Market, ICP, pricing model, presets, phases, open decisions |
| SL-SRS-001 | Software Requirements Specification | Tenant application (Part A) and platform control plane (Part B), NFRs, acceptance criteria |
| SL-ARC-002 | Design Principles & System Architecture | Principles, tenancy model, stack, layering, extension points, deployment modes |
| SL-DAT-003 | Data Model & Database Design | Schema, conventions, sequences, grading model, indexing |
| SL-SEC-004 | Multi-Tenancy, Security & Compliance | Threat model, isolation, RBAC, minors' data, jurisdictions, incident response |
| SL-LOC-005 | Localization & Country Readiness | Timezones, calendars, periods, grading conventions, names, i18n |
| SL-BIL-006 | Billing, Plans, Entitlements & Metering | Active-learner definition, metering, providers, lifecycle, licensing |
| SL-OPS-007 | Integrations & DevOps | Environments, drivers, Microsoft 365, deliverability, CI/CD, scaling |
| SL-PLN-008 | Roadmap & Delivery Plan | Phases, estimates, milestones, scope control, risk, budget |

Document IDs use an `SL-` prefix rather than a product prefix, so a product rename
invalidates no reference.

## Structure

- `specs/` — the documents as distributed to stakeholders (.docx)
- `generators/` — the scripts that produce them; edit these, then regenerate, so the
  documents stay versioned rather than becoming untracked binaries that drift
- `adr/` — architecture decision records, dated and numbered
- `SIGN-UP.md` — self-serve signup: the form and its throttling, confirming the address before anything is created, trial reminders and expiry
- `SIGN-IN.md` — emailed sign-in codes for operators and academy staff, the optional authenticator app and recovery codes
- `BILLING-PAYMENT-METHOD.md` — how an academy adds a card, sees what it pays with, switches to invoicing, and converts a trial in one step
- `BILLING-INVOICE-PDF.md` — invoices as documents: one set of figures behind both the API and the PDF, what a draft says, who may download one
- `WELCOME-SEQUENCE.md` — onboarding emails chosen by what an academy has set up, not by elapsed days
- `CANCELLATION.md` — what an academy is told before cancelling, the three dates, and the sweep that makes them true
- `DEPLOYMENT.md` — staging and production on the Oracle server: images, Portainer stacks, Cloudflare Tunnel or Nginx Proxy Manager, promotion and rollback, nightly backups and the weekly restore drill
- `SELF-HOSTED.md` — a school running its own copy: one command to install, one to upgrade, and how to roll back when an upgrade goes wrong
- `SELF-HOSTED-LICENCE.md` — self-hosted installs: the signed licence file, verifying it offline, what a full cap or an expired licence does and does not stop
- `LEARNER-IMPORT.md` — importing learners and guardians from a spreadsheet: template, preview, commit
- `LEARNER-EXPORT.md` — exporting the learner list: one query and one column catalogue behind both the screen and the file, and who may download one
- `PORTAL.md` — the read-only portal for guardians and adult learners: who gets one, what it shows, and what it never shows.
- `LOAD-TEST.md` — the nightly run at thirty academies of five hundred: how to measure it, what it measured, and why the cost of a report is the PDF rather than the database

## Regenerating

```bash
cd docs/generators
npm install docx
node d00_vision.js && node d01_srs.js && node d02_arch.js
node d03_04.js && node d05_06.js && node d07_08.js
```

## Decision records

| ADR | Decision |
|---|---|
| 001 | Admin panel first, custom frontend later (staff interface superseded by 004) |
| 002 | Shared database with row-level tenant isolation |
| 003 | Cost-aware defaults with documented upgrade triggers |
| 004 | A Next.js staff client on the API (`web/`) |

Add one whenever a choice would be expensive to reverse or puzzling to a newcomer.
