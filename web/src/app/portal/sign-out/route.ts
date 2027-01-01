import { redirect } from "next/navigation";

import { clearPortalToken } from "@/lib/portal/session";

/**
 * Where a portal token that no longer works lands.
 *
 * The cookie is cleared before the sign-in page is shown, so a revoked link does not leave the
 * browser trying the same dead token on every page.
 */
export async function GET() {
  await clearPortalToken();
  redirect("/portal/sign-in");
}
