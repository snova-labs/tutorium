# The welcome sequence

Onboarding emails are chosen by what an academy has actually set up, not by how long ago they
signed up (SL-405).

## Why

The ordinary failure of a welcome sequence is that it is scheduled at signup: "here is how to add
your first class" arrives on day three, to somebody who added eleven of them on day one. It makes
a product look like it is not paying attention, and it trains people to ignore the messages that
would have helped.

So nothing is queued ahead. `platform:welcome` runs each morning, reads
`OnboardingChecklist` as it stands for every academy, and picks the message that fits that state.
A message can therefore only ever describe work that is still undone.

## The messages

| | sent when |
|---|---|
| `welcome` | first contact, naming the step they are actually on |
| `stalled:<step>` | they started and stopped — named for the step they stopped on |
| `ready_to_teach` | the first time a teacher could take a register, whatever is left on the checklist |
| `finished` | every step is done. The last message; nothing follows it |

Each is recorded in `tenants.welcome_emails_sent` once sent. That column is a log of what has gone
out, never a record of where the academy has got to: progress is derived from their data every
time, so the column can only stop a message being sent twice.

A nudge is keyed to its step, so **finishing a step retires its nudge for good** rather than
leaving one queued to arrive after the work is done.

## Where time comes in

Once, in `WelcomeSequence::STALLED_AFTER_DAYS` (2), and only to decide whether it is reasonable to
speak at all. It never decides what is said.

"Stopped" is measured from the academy's **last real piece of work** — the most recent record
across brands, locations, courses, batches, timetables, sessions, staff and enrolments — not from
signup. Somebody setting up steadily over a fortnight is never nudged for being slow. That figure
is derived rather than stored, for the same reason the checklist is: a column would survive the
thing it was about being deleted.

## When it stays quiet

- The academy closed the checklist (`onboarding_dismissed_at`). Dismissing it is a request to be
  left alone, and the sequence honours it.
- The academy is not in trial or active — a suspended or cancelled account gets no onboarding mail.
- Every message it had has been sent.
