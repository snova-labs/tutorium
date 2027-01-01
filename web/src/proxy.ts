import { NextResponse, type NextRequest } from "next/server";

const SESSION_COOKIE = "tutorium_session";
const PORTAL_COOKIE = "tutorium_portal";

/**
 * Send anyone without a session to sign in, before any page renders. Signing up, confirming an emailed
 * signup link, accepting an invitation and the demo page are open to everyone, signed in or not.
 *
 * A first gate only: it checks that a session cookie exists, not that it is valid. The API decides
 * that on every call, and a rejected token sends the person back here through /sign-out.
 */
export function proxy(request: NextRequest) {
  const path = request.nextUrl.pathname;

  // The portal is its own door, with its own cookie. A guardian has no staff session and must not
  // be sent to the staff sign-in, and a teacher signed in here is not thereby signed in there.
  if (path.startsWith("/portal")) {
    return portalProxy(request);
  }

  const signedIn = request.cookies.has(SESSION_COOKIE);
  const onSignIn = request.nextUrl.pathname.startsWith("/sign-in");

  const open = ["/sign-up", "/invitations/", "/demo"];

  if (open.some((path) => request.nextUrl.pathname.startsWith(path))) {
    return NextResponse.next();
  }

  if (!signedIn && !onSignIn) {
    return NextResponse.redirect(new URL("/sign-in", request.url));
  }

  if (signedIn && onSignIn) {
    return NextResponse.redirect(new URL("/", request.url));
  }

  return NextResponse.next();
}

function portalProxy(request: NextRequest) {
  const path = request.nextUrl.pathname;
  const signedIn = request.cookies.has(PORTAL_COOKIE);

  // Signing out has to work whatever state the cookie is in: it is how a dead token is cleared.
  if (path.startsWith("/portal/sign-out")) {
    return NextResponse.next();
  }

  if (!signedIn && !path.startsWith("/portal/sign-in")) {
    return NextResponse.redirect(new URL("/portal/sign-in", request.url));
  }

  if (signedIn && path.startsWith("/portal/sign-in")) {
    return NextResponse.redirect(new URL("/portal", request.url));
  }

  return NextResponse.next();
}

export const config = {
  matcher: ["/((?!_next/static|_next/image|favicon.ico|sign-out).*)"],
};
