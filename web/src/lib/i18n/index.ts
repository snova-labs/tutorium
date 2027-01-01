import { en, type Dictionary } from "@/lib/i18n/en";
import { DEFAULT_LOCALE, directionOf, localeOrDefault, type Direction } from "@/lib/i18n/locales";

export type { Dictionary, Direction };
export { DEFAULT_LOCALE, directionOf, localeOrDefault };

/**
 * The catalogues that exist. A language absent from here falls back to English rather than
 * rendering keys: a person who has set Arabic and meets an untranslated screen should still be
 * able to use it.
 */
const CATALOGUES: Record<string, Dictionary> = { en };

export function dictionaryFor(code: string | null | undefined): Dictionary {
  return CATALOGUES[code ?? ""] ?? CATALOGUES[DEFAULT_LOCALE];
}

/**
 * The language for a page that has nobody to ask (SL-512).
 *
 * Two kinds of page cannot resolve a language from the signed-in staff member. A pre-auth page —
 * sign-in, sign-up, an invitation — renders before anyone is signed in at all. A guardian portal
 * page has a session, but not a staff one: its token cannot read the staff `me` endpoint, and
 * asking anyway is a redirect to the staff sign-in, which is no use to a guardian.
 *
 * Both get the default catalogue. When the portal API starts carrying the guardian's own
 * language, the portal pages move to a resolver of their own; until then English is the honest
 * answer rather than a guess.
 */
export const defaultLocalisation = { locale: DEFAULT_LOCALE, direction: directionOf(DEFAULT_LOCALE), t: en };
