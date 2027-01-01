"use client";

import {
  Building2,
  CreditCard,
  FileText,
  Gauge,
  GraduationCap,
  LayoutDashboard,
  Menu,
  Settings,
  UserCog,
  Users,
  X,
  type LucideIcon,
} from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState } from "react";

import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { useT } from "@/lib/i18n/provider";

/**
 * Icons are chosen by name, not passed as components: a layout is a server component, and a
 * component cannot cross that boundary as a prop. The names are ours, not lucide's, so the icon
 * set can change without touching the layout.
 */
const ICONS: Record<string, LucideIcon> = {
  home: LayoutDashboard,
  learners: Users,
  batches: GraduationCap,
  reports: FileText,
  team: UserCog,
  academy: Building2,
  billing: CreditCard,
  usage: Gauge,
  settings: Settings,
};

export interface NavItem {
  href: string;
  label: string;
  /** A key of ICONS. An unknown one simply renders without an icon. */
  icon: string;
}

function isActive(pathname: string, href: string): boolean {
  if (href === "/") {
    return pathname === "/";
  }

  // Segment-aware, so /billing does not light up for /billing-something, and /billing/usage as its
  // own item does not also light up /billing.
  return pathname === href || pathname.startsWith(`${href}/`);
}

function NavLinks({ items, onNavigate }: { items: NavItem[]; onNavigate?: () => void }) {
  const t = useT();
  const pathname = usePathname();

  // The most specific matching item wins, so /billing/usage never lights up two rows at once.
  const current = items
    .filter((item) => isActive(pathname, item.href))
    .sort((a, b) => b.href.length - a.href.length)[0]?.href;

  return (
    <nav aria-label={t.nav.label} className="flex flex-col gap-0.5">
      {items.map((item) => {
        const Icon = ICONS[item.icon];
        const active = item.href === current;

        return (
          <Link
            key={item.href}
            href={item.href}
            onClick={onNavigate}
            aria-current={active ? "page" : undefined}
            className={cn(
              "flex items-center gap-2.5 rounded-md px-3 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground",
              active && "bg-accent text-foreground",
            )}
          >
            {Icon && <Icon aria-hidden className="size-4 shrink-0" />}
            <span className="truncate">{item.label}</span>
          </Link>
        );
      })}
    </nav>
  );
}

function Brand({ tenantName }: { tenantName: string }) {
  return (
    <div className="flex items-center gap-2.5 px-5 py-1">
      <span className="grid size-7 shrink-0 place-items-center rounded-md bg-primary text-xs font-bold text-primary-foreground">
        T
      </span>
      {/* dir="auto": an academy's own name is whatever script the academy writes in, and a Latin
          name inside an Arabic interface is ordinary. Without it the browser lays the name out in
          the surrounding direction and truncates it from the wrong end. */}
      <span dir="auto" className="truncate text-sm font-semibold">
        {tenantName}
      </span>
    </div>
  );
}

/**
 * The academy's own chrome: who you are, where you can go, and the way out.
 *
 * A sidebar rather than a row of links across the top. The list of places grows with what the
 * academy has turned on, and a row that scrolls sideways hides the last few; a column does not,
 * and leaves the width of the page for the work itself.
 *
 * `footer` is the sign-out form, passed down rather than built here: it is a server-rendered POST
 * form, which is what keeps signing out a real request rather than a fetch this component owns.
 */
export function AppNav({
  items,
  tenantName,
  userName,
  footer,
}: {
  items: NavItem[];
  tenantName: string;
  userName: string;
  footer: React.ReactNode;
}) {
  const t = useT();
  const [open, setOpen] = useState(false);

  useEffect(() => {
    if (!open) {
      return;
    }

    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        setOpen(false);
      }
    };

    document.addEventListener("keydown", onKey);

    return () => document.removeEventListener("keydown", onKey);
  }, [open]);

  // Following a link on a phone must put the drawer away; leaving it over the page the person
  // just asked for would hide the thing they came to see. Closed on the link's own click rather
  // than by watching the path: tapping the page you are already on closes it too, and nothing
  // has to re-render first.
  const panel = (onNavigate?: () => void) => (
    <div className="flex h-full flex-col gap-4 py-4">
      <Brand tenantName={tenantName} />
      <div className="flex-1 overflow-y-auto px-2">
        <NavLinks items={items} onNavigate={onNavigate} />
      </div>
      <div className="border-t px-5 pt-3">
        <p dir="auto" className="truncate text-xs text-muted-foreground">
          {userName}
        </p>
        <div className="mt-1 [&_button]:px-0">{footer}</div>
      </div>
    </div>
  );

  return (
    <>
      {/* Narrow screens: a bar with the way in, and the drawer it opens. */}
      <header className="flex items-center gap-2 border-b bg-card px-3 py-2 md:hidden">
        <Button
          type="button"
          variant="ghost"
          size="sm"
          aria-label={t.nav.openMenu}
          aria-expanded={open}
          onClick={() => setOpen(true)}
        >
          <Menu aria-hidden className="size-4" />
        </Button>
        {/* dir="auto": an academy's own name is whatever script the academy writes in, and a Latin
          name inside an Arabic interface is ordinary. Without it the browser lays the name out in
          the surrounding direction and truncates it from the wrong end. */}
      <span dir="auto" className="truncate text-sm font-semibold">
        {tenantName}
      </span>
      </header>

      {open && (
        <div className="fixed inset-0 z-50 md:hidden">
          <button
            type="button"
            aria-label={t.nav.closeMenu}
            className="absolute inset-0 bg-black/40"
            onClick={() => setOpen(false)}
          />
          <div className="absolute inset-y-0 start-0 w-64 border-e bg-card shadow-lg">
            <Button
              type="button"
              variant="ghost"
              size="sm"
              aria-label={t.nav.closeMenu}
              className="absolute end-2 top-2"
              onClick={() => setOpen(false)}
            >
              <X aria-hidden className="size-4" />
            </Button>
            {panel(() => setOpen(false))}
          </div>
        </div>
      )}

      {/* Wide screens: always there, so the place you are is always visible. */}
      <aside
        id="app-sidebar"
        className="sticky top-0 hidden h-svh w-60 shrink-0 border-e bg-card md:block"
      >
        {panel()}
      </aside>
    </>
  );
}
