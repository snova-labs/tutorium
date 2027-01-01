# The language the interface is read in

The staff client draws every word from a catalogue rather than from the components themselves,
and the shell carries the direction the chosen language reads in. Changing language is one
setting; nothing about the data, the API or the reports changes with it.

## What decides the language

Two values, both already on the `me` payload every screen fetches, so reading in another
language costs no extra request:

| Source | Meaning |
| --- | --- |
| `tenant.locale` | The academy's language, from the `locale.language` setting. The default for everybody in it. |
| `locale` | A language this person chose for themselves. |

A person's own language wins. Somebody hired across a border reads their own language at an
academy that works in another, which is ordinary at a school that hires abroad rather than
exotic.

`users.locale` is null unless the person has actually chosen — a locale stored on a user means an
override, so defaulting it to `en` would make every user an override and leave the academy's own
setting with nothing to do.

Two kinds of page have nobody to ask and use the default catalogue:

- **Pre-auth** — sign-in, sign-up, accepting an invitation. Nobody is signed in, so there is no
  academy and no person.
- **The guardian portal.** A guardian has a session, but not a staff one: its token cannot read
  the staff `me` endpoint. When the portal API starts carrying the guardian's own language, the
  portal moves to a resolver of its own.

## The catalogue

`web/src/lib/i18n/en.ts` holds every string, grouped by the screen it belongs to. A language is
added as a sibling file and registered in `web/src/lib/i18n/index.ts`.

Strings that need a value are **functions**, not templates with placeholders:

```ts
progress: (done: number, total: number) => `${done} of ${total} done`,
addThing: (noun: string) => `Add ${noun}`,
```

There is no parser to learn, TypeScript checks that every caller passes what the string needs,
and a language with harder rules than English can express them directly — Arabic has six plural
forms and no two-branch template survives that, whereas a function written by whoever translates
the file can simply say what Arabic does.

Word order is part of the string for the same reason. `Add ${noun}` is two words in this order in
English and is not in Turkish, Japanese or Arabic, so the catalogue owns the arrangement rather
than the component assembling it from parts.

### What the catalogue must never contain

The seven terminology nouns — learner, guardian, batch, course, period, session, assessment — are
the **academy's** words, not the language's. An academy that calls them "Students" still calls
them that when the interface is in Arabic, and a translated noun would quietly overrule a setting
the academy made on purpose. Every string that needs one takes it as a value:

```ts
nobodyToSend: (guardian: string) => `Nobody: add a ${guardian} who receives reports`,
```

A test walks every string in the catalogue and fails if one spells a terminology noun out. Three
exceptions are listed in it by name, each because there is no academy to ask or because the word
means something else (billing's "this period" is the stretch an invoice covers, not the academy's
reporting period).

## Which languages are offered

`web/src/lib/i18n/locales.ts` lists every language the client knows how to render, with the
direction it reads in. `isTranslated` decides whether an academy may actually choose it: a
half-translated interface is worse than an English one, because it looks broken rather than
unfinished. A language is listed before it is translated so that its **layout** can be exercised
— the layout work and the translation are separate jobs, and the layout one can be finished
first.

Today only English is offered. Arabic, Urdu and Nepali are listed for layout.

## Right to left

Direction belongs to the language. Setting `dir` is what makes the browser mirror layout, text
selection and caret movement, and no amount of CSS reproduces that faithfully. Everything in the
client uses logical properties — `ps-`/`pe-`, `ms-`/`me-`, `text-start`/`text-end`, `start-`/
`end-`, `border-s`/`border-e` — so that flipping one attribute is all it takes. **Never** add
`pl-`, `pr-`, `ml-`, `mr-`, `text-left`, `text-right`, `left-`, `right-`, `border-l` or
`border-r` to a component that renders in the shell.

`dir` sits on the signed-in shell rather than on `<html>`, because the root layout renders before
anyone is signed in and so cannot know the language. The subtree mirrors correctly; what is left
behind is the document scrollbar, which stays on the right. Moving that too would mean carrying
the language in a cookie so the root layout could read it without a request, and that is a second
source of truth to keep in step for one scrollbar.

### `dir="auto"` on anything that might not be in the interface's language

A Latin name inside an Arabic interface is ordinary, and so is the reverse. Without `dir="auto"`
the browser lays such text out in the surrounding direction, which truncates a name from the
wrong end, moves the full stop of a sentence to the wrong side, and reorders the digits in
"5 of 6 done". The card and alert primitives (`CardTitle`, `CardDescription`, `AlertTitle`,
`AlertDescription`) carry it by default, as do the page header and the academy and user names in
the sidebar. Add it to anything else that renders academy data.

### What functions cost at the server-to-client boundary

A function cannot be handed from a server component to a client one — React has nothing to
serialise it as, and the page fails to **render**, not to compile. So the provider carries the
language's name and direction only, and a client component imports the catalogue and looks the
language up through `useT()`.

The cost is that a client bundle carries every catalogue it can reach. With one language that is
a few kilobytes; if this grows to several, `dictionaryFor` becomes a per-language dynamic import
and nothing above it has to change.

## Adding a language

1. Copy `en.ts` to `<code>.ts` and translate the values, keeping every key. Rewrite the functions
   so they follow that language's own rules for plurals and word order.
2. Register it in `CATALOGUES` in `index.ts`.
3. Set `isTranslated: true` in `locales.ts`, and confirm its `direction`.
4. Add it to the `locale.language` choices in `config/settings.php`.
5. Run the client tests: one of them fails if the new catalogue is missing a key English has.

## What is not translated

Reports and emails are rendered by the server from Blade templates and are outside this
catalogue. A report goes to a guardian, who may well not read the language the staff work in, so
it belongs with the guardian's own language rather than the interface's — a separate piece of
work.
