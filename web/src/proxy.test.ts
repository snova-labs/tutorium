import { NextRequest } from "next/server";
import { describe, expect, it } from "vitest";

import { proxy } from "@/proxy";

const request = (path: string, cookie?: string): NextRequest => {
  const nextRequest = new NextRequest(new URL(`http://localhost${path}`));

  if (cookie !== undefined) {
    nextRequest.cookies.set(cookie, "a-token");
  }

  return nextRequest;
};

const goesTo = (path: string, cookie?: string): string | null => {
  const response = proxy(request(path, cookie));
  const location = response.headers.get("location");

  return location === null ? null : new URL(location).pathname;
};

describe("the two doors", () => {
  it("sends a visitor with no staff session to the staff sign-in", () => {
    expect(goesTo("/learners")).toBe("/sign-in");
  });

  it("sends a visitor with no portal session to the portal sign-in", () => {
    // Not the staff sign-in: a guardian has no staff account to offer it, and being sent to a
    // page that asks for one reads as "you are not allowed here".
    expect(goesTo("/portal")).toBe("/portal/sign-in");
    expect(goesTo("/portal/reports")).toBe("/portal/sign-in");
  });

  it("does not treat a staff session as a portal session, or the other way about", () => {
    expect(goesTo("/portal", "tutorium_session")).toBe("/portal/sign-in");
    expect(goesTo("/learners", "tutorium_portal")).toBe("/sign-in");
  });

  it("lets each signed-in person through their own door", () => {
    expect(goesTo("/learners", "tutorium_session")).toBeNull();
    expect(goesTo("/portal/reports", "tutorium_portal")).toBeNull();
  });

  it("sends someone already signed in away from the sign-in page they do not need", () => {
    expect(goesTo("/sign-in", "tutorium_session")).toBe("/");
    expect(goesTo("/portal/sign-in", "tutorium_portal")).toBe("/portal");
  });

  it("lets a portal sign-out through whatever the cookie says", () => {
    // How a revoked token is cleared. Redirecting it to sign-in would leave the dead cookie in
    // place, and the browser trying it again on the next page.
    expect(goesTo("/portal/sign-out")).toBeNull();
    expect(goesTo("/portal/sign-out", "tutorium_portal")).toBeNull();
  });

  it("keeps signing up and the demo page open to everyone", () => {
    expect(goesTo("/sign-up")).toBeNull();
    expect(goesTo("/demo")).toBeNull();
  });
});
