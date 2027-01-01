/**
 * The languages the interface can be shown in, and which way each one reads (SL-512).
 *
 * Direction belongs to the language, not to a stylesheet or a feature flag. Setting `dir` is what
 * makes the browser mirror layout, text selection and caret movement, and no amount of CSS
 * reproduces that faithfully. Everything else in the client uses logical properties (`ps-`, `me-`,
 * `text-start`) so that flipping this one attribute is all it takes.
 *
 * It is set on the signed-in shell rather than on <html>, because the root layout renders before
 * anyone is signed in and so cannot know the language. The subtree mirrors correctly; what is
 * left behind is the document scrollbar, which stays on the right. Moving that too would mean
 * carrying the language in a cookie so the root layout could read it without a request, and that
 * is a second source of truth to keep in step for one scrollbar.
 */

export type Direction = "ltr" | "rtl";

export type LocaleDefinition = {
  /** BCP 47 tag, used verbatim as the document's `lang`. */
  code: string;
  /** The language's own name for itself, which is what a person scanning a list looks for. */
  endonym: string;
  direction: Direction;
};

/**
 * Every language the client knows how to render, whether or not a complete catalogue exists yet.
 *
 * A language is listed here so that its direction is known and its layout can be exercised before
 * a word of it is translated — the layout bugs and the translation are separate pieces of work,
 * and the layout one can be finished first. `isTranslated` is what decides whether an academy may
 * actually choose it.
 */
export const LOCALES: Record<string, LocaleDefinition & { isTranslated: boolean }> = {
  en: { code: "en", endonym: "English", direction: "ltr", isTranslated: true },
  ar: { code: "ar", endonym: "العربية", direction: "rtl", isTranslated: false },
  ur: { code: "ur", endonym: "اردو", direction: "rtl", isTranslated: false },
  ne: { code: "ne", endonym: "नेपाली", direction: "ltr", isTranslated: false },
};

export const DEFAULT_LOCALE = "en";

export function localeOrDefault(code: string | null | undefined): LocaleDefinition {
  return LOCALES[code ?? ""] ?? LOCALES[DEFAULT_LOCALE];
}

/** Which way a language reads. Unknown languages read left to right rather than failing. */
export function directionOf(code: string | null | undefined): Direction {
  return localeOrDefault(code).direction;
}

/** The languages an academy may actually choose: the ones somebody has finished translating. */
export function translatedLocales(): LocaleDefinition[] {
  return Object.values(LOCALES).filter((l) => l.isTranslated);
}
