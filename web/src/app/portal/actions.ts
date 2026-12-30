"use server";

import { redirect } from "next/navigation";

import { isApiError } from "@/lib/api-error";
import { portalApi } from "@/lib/portal/api";
import {
  clearPortalToken,
  getPortalChoices,
  type PortalChoice,
  setPortalChoices,
  setPortalToken,
} from "@/lib/portal/session";

export interface PortalSignInState {
  step: "email" | "code" | "choose";
  email: string;
  error?: string;
  notice?: string;
  /** Academy names only. The tokens behind them stay in an httpOnly cookie. */
  choices?: string[];
}

const initialNotice = "If that address is linked to an academy, a sign-in code is on its way.";

/**
 * Sign in to the portal: an address, then the code emailed to it.
 *
 * Asking for a code says the same thing whichever address is given, so the form cannot be used to
 * find out whose address an academy holds.
 */
export async function portalSignIn(
  previous: PortalSignInState,
  formData: FormData,
): Promise<PortalSignInState> {
  const email = String(formData.get("email") ?? previous.email).trim();
  const code = String(formData.get("code") ?? "").trim();

  if (email === "") {
    return { step: "email", email, error: "Enter your email address." };
  }

  if (code === "") {
    try {
      const response = await portalApi<{ data: { message?: string } }>("auth/code", {
        method: "POST",
        anonymous: true,
        json: { email },
      });

      return { step: "code", email, notice: response.data.message ?? initialNotice };
    } catch (error) {
      if (!isApiError(error)) {
        throw error;
      }

      return { step: "email", email, error: error.field("email") ?? error.message };
    }
  }

  let sessions: PortalChoice[];

  try {
    const response = await portalApi<{ data: { sessions: PortalChoice[] } }>("auth/token", {
      method: "POST",
      anonymous: true,
      json: { email, code },
    });
    sessions = response.data.sessions;
  } catch (error) {
    if (!isApiError(error)) {
      throw error;
    }

    return { step: "code", email, error: error.field("code") ?? error.message };
  }

  if (sessions.length === 0) {
    return { step: "code", email, error: "That code did not work. Ask for another." };
  }

  if (sessions.length === 1) {
    await setPortalToken(sessions[0].token);
    redirect("/portal");
  }

  // A parent with a child at two academies. Each academy is its own portal, so they pick one.
  await setPortalChoices(sessions);

  return { step: "choose", email, choices: sessions.map((session) => session.academy) };
}

export async function choosePortal(formData: FormData): Promise<void> {
  const index = Number(formData.get("index") ?? -1);
  const choices = await getPortalChoices();
  const chosen = choices[index];

  if (chosen === undefined) {
    redirect("/portal/sign-in");
  }

  await setPortalToken(chosen.token);
  redirect("/portal");
}

export async function portalSignOut(): Promise<void> {
  try {
    await portalApi("auth/logout", { method: "POST" });
  } catch {
    // The token may already be gone. The cookie goes either way.
  }

  await clearPortalToken();
  redirect("/portal/sign-in");
}
