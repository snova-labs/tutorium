import type { Metadata } from "next";
import Link from "next/link";

import { portalSignOut } from "@/app/portal/actions";
import { Button } from "@/components/ui/button";
import { portalApi } from "@/lib/portal/api";

export const metadata: Metadata = {
  title: { default: "Portal", template: "%s · Portal" },
};

interface Viewer {
  data: { viewer: { name: string }; academy: { name: string } };
}

export default async function PortalLayout({ children }: { children: React.ReactNode }) {
  // Two destinations, so a bar rather than the staff sidebar: a column of two would be a column
  // of mostly nothing.
  const { data } = await portalApi<Viewer>("me");

  return (
    <div className="flex min-h-dvh flex-col">
      <header className="border-b">
        <div className="mx-auto flex w-full max-w-3xl flex-wrap items-center gap-x-4 gap-y-2 p-4">
          <Link href="/portal" className="font-semibold">
            {data.academy.name}
          </Link>

          <nav className="flex items-center gap-4 text-sm">
            <Link href="/portal" className="text-muted-foreground hover:text-foreground">
              Overview
            </Link>
            <Link href="/portal/reports" className="text-muted-foreground hover:text-foreground">
              Reports
            </Link>
          </nav>

          <div className="ml-auto flex items-center gap-3">
            <span className="text-sm text-muted-foreground">{data.viewer.name}</span>
            <form action={portalSignOut}>
              <Button type="submit" variant="ghost" size="sm">
                Sign out
              </Button>
            </form>
          </div>
        </div>
      </header>

      <main className="mx-auto w-full max-w-3xl flex-1 p-4 sm:p-6">{children}</main>
    </div>
  );
}
