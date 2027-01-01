import "server-only";

import { cache } from "react";

import { dictionaryFor } from "@/lib/i18n";
import { directionOf, localeOrDefault, type Direction } from "@/lib/i18n/locales";
import type { Dictionary } from "@/lib/i18n/en";
import { getMe } from "@/lib/me";

export type Localisation = { locale: string; direction: Direction; t: Dictionary };

/**
 * The language this request is rendered in, resolved once however many components ask (SL-512).
 *
 * A person's own language wins over the academy's. Somebody who has set their account to Arabic
 * reads Arabic at an academy that works in English, which is the ordinary case at a school that
 * hires across a border, not an exotic one. Both come from the `me` payload that every page
 * already fetches, so this costs no extra request.
 */
export const getLocalisation = cache(async (): Promise<Localisation> => {
  const me = await getMe();
  const code = localeOrDefault(me.locale ?? me.tenant.locale).code;

  return { locale: code, direction: directionOf(code), t: dictionaryFor(code) };
});
