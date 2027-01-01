import { describe, expect, it } from "vitest";

import { en } from "@/lib/i18n/en";
import { dictionaryFor } from "@/lib/i18n";
import { DEFAULT_LOCALE, LOCALES, directionOf, localeOrDefault, translatedLocales } from "@/lib/i18n/locales";

/** Every leaf path in a catalogue, so two catalogues can be compared for completeness. */
function paths(value: unknown, prefix = ""): string[] {
  if (typeof value !== "object" || value === null) {
    return [prefix];
  }

  return Object.entries(value as Record<string, unknown>).flatMap(([k, v]) =>
    paths(v, prefix ? `${prefix}.${k}` : k),
  );
}

/** Every leaf value in a catalogue, with the path that reaches it. */
function values(value: unknown, prefix = ""): [string, unknown][] {
  if (typeof value !== "object" || value === null) {
    return [[prefix, value]];
  }

  return Object.entries(value as Record<string, unknown>).flatMap(([k, v]) =>
    values(v, prefix ? `${prefix}.${k}` : k),
  );
}

describe("languages", () => {
  it("knows which way each one reads", () => {
    expect(directionOf("ar")).toBe("rtl");
    expect(directionOf("ur")).toBe("rtl");
    expect(directionOf("ne")).toBe("ltr");
    expect(directionOf("en")).toBe("ltr");
  });

  it("reads left to right for a language it has never heard of", () => {
    // A stored value we do not recognise must not leave the page without a direction.
    expect(directionOf("klingon")).toBe("ltr");
    expect(directionOf(null)).toBe("ltr");
    expect(localeOrDefault("klingon").code).toBe(DEFAULT_LOCALE);
  });

  it("offers only languages somebody has finished translating", () => {
    const offered = translatedLocales().map((l) => l.code);

    expect(offered).toContain("en");
    // Listed so their layout can be exercised, but not yet offered to an academy: a half
    // translated interface is worse than an English one, because it looks broken rather than
    // unfinished.
    expect(offered).not.toContain("ar");
    expect(Object.keys(LOCALES)).toContain("ar");
  });

  it("gives every language a direction and a name of its own", () => {
    for (const [code, definition] of Object.entries(LOCALES)) {
      expect(definition.code, code).toBe(code);
      expect(definition.endonym.length, code).toBeGreaterThan(0);
      expect(["ltr", "rtl"], code).toContain(definition.direction);
    }
  });
});

describe("the catalogue", () => {
  it("falls back to English rather than rendering keys", () => {
    // Arabic has no catalogue yet. A person who has somehow been given it still reads words.
    expect(dictionaryFor("ar")).toBe(en);
    expect(dictionaryFor(null)).toBe(en);
    expect(dictionaryFor("en")).toBe(en);
  });

  it("is complete in every language that claims to be translated", () => {
    const expected = paths(en).sort();

    for (const locale of translatedLocales()) {
      expect(paths(dictionaryFor(locale.code)).sort(), locale.code).toEqual(expected);
    }
  });

  it("leaves the academy's own words out of it", () => {
    // Terminology is the academy's, not the language's: an academy that calls them "Students"
    // still calls them that when the interface is in Arabic. A catalogue string that spelled one
    // of these nouns out would quietly overrule a setting the academy made on purpose, so every
    // string that needs one takes it as a value instead.
    //
    // Three exceptions, each deliberate. Two have no academy to ask: the sign-in page renders
    // before anybody is signed in, and a guardian's portal token cannot read the terminology API,
    // so both use generic English. The third is a different word that happens to be spelled the
    // same: billing's "this period" is the stretch an invoice covers, not the academy's
    // reporting period, and renaming the latter must not change the former.
    const allowed = new Set(["signIn.blurb", "portal.noPeriod", "billing.thisPeriod"]);
    const nouns = ["learner", "guardian", "batch", "course", "period", "session", "assessment"];
    const sentinel = "\u2764";

    for (const [path, value] of values(en)) {
      if (allowed.has(path)) {
        continue;
      }

      // A function's own text is what matters; its values arrive at runtime, so they are fed a
      // sentinel that cannot collide with any noun.
      const text =
        typeof value === "function"
          ? (value as (...a: string[]) => string)(...Array.from({ length: value.length }, () => sentinel))
          : String(value);

      for (const noun of nouns) {
        expect(text.toLowerCase(), `${path} (${noun})`).not.toMatch(new RegExp(`\\b${noun}s?\\b`));
      }
    }
  });

  it("takes a value for every string that needs one", () => {
    // Word order belongs to the translator, so a string with a value in it is a function rather
    // than something the caller assembles.
    expect(en.common.addThing("students")).toBe("Add students");
    expect(en.home.trialTitle(1, null)).toBe("Trial: 1 day left");
    expect(en.home.trialTitle(4, "12 Jan")).toBe("Trial: 4 days left, ending 12 Jan");
    expect(en.home.progress(5, 6)).toBe("5 of 6 done");
  });
});
