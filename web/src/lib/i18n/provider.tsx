"use client";

import { createContext, useContext } from "react";

import { dictionaryFor } from "@/lib/i18n";
import type { Dictionary } from "@/lib/i18n/en";
import { DEFAULT_LOCALE, directionOf, type Direction } from "@/lib/i18n/locales";

/**
 * What crosses the server-to-client boundary: the language's name, and nothing else (SL-512).
 *
 * Not the catalogue. Strings that need a value are functions, and a function cannot be handed
 * from a server component to a client one — React has nothing to serialise it as, and the page
 * fails to render rather than failing to compile. The catalogues are plain modules, so a client
 * component imports the one it needs and looks the language up here instead.
 *
 * The cost is that a client bundle carries every catalogue it can reach. With one language that
 * is a few kilobytes; if this grows to several, the lookup becomes a per-language dynamic import
 * and nothing above it has to change.
 */
type LocaleState = { locale: string; direction: Direction };

const LocaleContext = createContext<LocaleState>({
  locale: DEFAULT_LOCALE,
  direction: directionOf(DEFAULT_LOCALE),
});

export function LocaleProvider({ value, children }: { value: LocaleState; children: React.ReactNode }) {
  // Narrowed deliberately: whatever the caller resolved, only these two plain strings travel.
  return (
    <LocaleContext.Provider value={{ locale: value.locale, direction: value.direction }}>
      {children}
    </LocaleContext.Provider>
  );
}

/** The catalogue, inside a client component. Server components call getLocalisation() instead. */
export function useT(): Dictionary {
  return dictionaryFor(useContext(LocaleContext).locale);
}

export function useDirection(): Direction {
  return useContext(LocaleContext).direction;
}
