import "server-only";

import { cookies } from "next/headers";

import { PORTAL_CHOICES_COOKIE, PORTAL_SESSION_COOKIE, PORTAL_SESSION_HOURS } from "@/lib/config";

/** One academy a sign-in opened, waiting to be picked. */
export interface PortalChoice {
  academy: string;
  name: string;
  kind: string;
  token: string;
}

/**
 * The portal's token, in its own httpOnly cookie.
 *
 * Separate from the staff cookie so that a teacher who is also a parent can be signed in to both
 * at once, and so that signing out of one does not sign them out of the other.
 */
export async function getPortalToken(): Promise<string | null> {
  return (await cookies()).get(PORTAL_SESSION_COOKIE)?.value ?? null;
}

export async function setPortalToken(token: string): Promise<void> {
  (await cookies()).set(PORTAL_SESSION_COOKIE, token, {
    httpOnly: true,
    secure: process.env.NODE_ENV === "production",
    sameSite: "lax",
    path: "/",
    maxAge: PORTAL_SESSION_HOURS * 60 * 60,
  });
}

export async function clearPortalToken(): Promise<void> {
  const jar = await cookies();

  jar.delete(PORTAL_SESSION_COOKIE);
  jar.delete(PORTAL_CHOICES_COOKIE);
}

export async function setPortalChoices(choices: PortalChoice[]): Promise<void> {
  (await cookies()).set(PORTAL_CHOICES_COOKIE, JSON.stringify(choices), {
    httpOnly: true,
    secure: process.env.NODE_ENV === "production",
    sameSite: "lax",
    path: "/",
    // Long enough to read the list and click, not long enough to be a second way in.
    maxAge: 10 * 60,
  });
}

export async function getPortalChoices(): Promise<PortalChoice[]> {
  const raw = (await cookies()).get(PORTAL_CHOICES_COOKIE)?.value;

  if (raw === undefined) {
    return [];
  }

  try {
    const parsed: unknown = JSON.parse(raw);

    return Array.isArray(parsed) ? (parsed as PortalChoice[]) : [];
  } catch {
    return [];
  }
}
