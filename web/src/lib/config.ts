import "server-only";

/** Where the Laravel API lives, as seen from the Next.js server. Never sent to the browser. */
export function apiBaseUrl(): string {
  return (process.env.API_BASE_URL ?? "http://127.0.0.1:8000/api/v1").replace(/\/+$/, "");
}

/** How long a signed-in browser keeps its session before signing in again. */
export const SESSION_HOURS = 12;

export const SESSION_COOKIE = "tutorium_session";

/**
 * The portal lives beside the staff API rather than inside it, because the people it answers to
 * hold no staff account. Same host, different prefix.
 */
export function portalApiBaseUrl(): string {
  return apiBaseUrl().replace(/\/api\/v1$/, "/portal/v1");
}

/** A portal token lasts a day, server-side. The cookie does not outlive it. */
export const PORTAL_SESSION_HOURS = 24;

export const PORTAL_SESSION_COOKIE = "tutorium_portal";

/**
 * Where the tokens of a multi-academy sign-in wait while the person picks one.
 *
 * httpOnly, like the session itself: a parent with a child at two academies is offered a choice
 * of names, and the tokens behind those names never reach the page.
 */
export const PORTAL_CHOICES_COOKIE = "tutorium_portal_choices";
