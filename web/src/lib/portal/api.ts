import "server-only";

import { type ApiOptions, type ApiRealm, realmApi, realmRawApi } from "@/lib/api";
import { portalApiBaseUrl } from "@/lib/config";
import { getPortalToken } from "@/lib/portal/session";

const portal: ApiRealm = {
  baseUrl: portalApiBaseUrl,
  token: getPortalToken,
  signIn: "/portal/sign-in",
  signOut: "/portal/sign-out",
};

export async function portalApi<T>(path: string, options: ApiOptions = {}): Promise<T> {
  return realmApi<T>(portal, path, options);
}

/** For the report PDF, which is streamed through rather than parsed. */
export async function portalRawApi(path: string, options: ApiOptions = {}): Promise<Response> {
  return realmRawApi(portal, path, options);
}
