import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

import { AppNav, type NavItem } from "@/components/app/app-nav";

const pathname = vi.hoisted(() => ({ current: "/" }));

vi.mock("next/navigation", () => ({ usePathname: () => pathname.current }));

const items: NavItem[] = [
  { href: "/", label: "Home", icon: "home" },
  { href: "/learners", label: "Trainees", icon: "learners" },
  { href: "/billing", label: "Billing", icon: "billing" },
  { href: "/billing/usage", label: "Usage", icon: "usage" },
];

const shell = (overrides: Partial<React.ComponentProps<typeof AppNav>> = {}) => (
  <AppNav
    items={items}
    tenantName="Northgate Academy"
    userName="Karen Vinson"
    footer={<button type="submit">Sign out</button>}
    {...overrides}
  />
);

describe("AppNav", () => {
  beforeEach(() => {
    pathname.current = "/";
  });

  it("marks only the page you are on", () => {
    pathname.current = "/learners";
    render(shell());

    expect(screen.getByRole("link", { name: "Trainees" })).toHaveAttribute("aria-current", "page");
    expect(screen.getByRole("link", { name: "Home" })).not.toHaveAttribute("aria-current");
  });

  it("marks the most specific item, never two at once", () => {
    // /billing/usage starts with /billing, so a plain prefix test would light up both rows and
    // leave the person unable to tell which page they are on.
    pathname.current = "/billing/usage";
    render(shell());

    expect(screen.getByRole("link", { name: "Usage" })).toHaveAttribute("aria-current", "page");
    expect(screen.getByRole("link", { name: "Billing" })).not.toHaveAttribute("aria-current");
  });

  it("does not light up a route that merely begins with the same letters", () => {
    pathname.current = "/billing-export";
    render(shell());

    expect(screen.getByRole("link", { name: "Billing" })).not.toHaveAttribute("aria-current");
  });

  it("keeps Home for the home page alone", () => {
    pathname.current = "/learners";
    render(shell());

    expect(screen.getByRole("link", { name: "Home" })).not.toHaveAttribute("aria-current");
  });

  it("shows the academy, the person and their way out", () => {
    render(shell());

    expect(screen.getAllByText("Northgate Academy").length).toBeGreaterThan(0);
    expect(screen.getByText("Karen Vinson")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Sign out" })).toBeInTheDocument();
  });

  it("opens and closes the narrow-screen drawer", async () => {
    const user = userEvent.setup();
    render(shell());

    const open = screen.getByRole("button", { name: "Open menu" });
    expect(open).toHaveAttribute("aria-expanded", "false");

    await user.click(open);
    expect(open).toHaveAttribute("aria-expanded", "true");

    // Two navigations exist while the drawer is open: the drawer's and the one the wide layout
    // keeps mounted. The drawer is the one with a way to close it.
    const closers = screen.getAllByRole("button", { name: "Close menu" });
    expect(closers.length).toBeGreaterThan(0);

    await user.click(closers[0]);
    expect(open).toHaveAttribute("aria-expanded", "false");
  });

  it("closes the drawer when a link in it is followed", async () => {
    const user = userEvent.setup();
    render(shell());

    const open = screen.getByRole("button", { name: "Open menu" });
    await user.click(open);
    expect(open).toHaveAttribute("aria-expanded", "true");

    // The drawer's own copy of the list, not the one the wide layout keeps mounted: leaving the
    // drawer over the page would hide the very thing the person asked for.
    const navs = screen.getAllByRole("navigation", { name: "Main" });
    await user.click(within(navs[0]).getByRole("link", { name: "Trainees" }));

    expect(open).toHaveAttribute("aria-expanded", "false");
  });

  it("renders only the items it is given", () => {
    render(shell({ items: [{ href: "/", label: "Home", icon: "home" }] }));

    const nav = within(screen.getByRole("navigation", { name: "Main" }));
    expect(nav.queryByRole("link", { name: "Billing" })).not.toBeInTheDocument();
  });
});
