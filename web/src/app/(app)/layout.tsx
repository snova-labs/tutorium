import { AppNav, type NavItem } from "@/components/app/app-nav";
import { Button } from "@/components/ui/button";
import { getMe, getTerms } from "@/lib/me";
import { can } from "@/lib/permissions";

export default async function AppLayout({ children }: LayoutProps<"/">) {
  const [me, terms] = await Promise.all([getMe(), getTerms()]);

  const items: NavItem[] = [
    { href: "/", label: "Home", icon: "home" },
    ...(can(me, "learners.view")
      ? [{ href: "/learners", label: terms.learner.plural, icon: "learners" }]
      : []),
    { href: "/batches", label: terms.batch.plural, icon: "batches" },
    ...(can(me, "reports.view_archive")
      ? [{ href: "/reports", label: "Reports", icon: "reports" }]
      : []),
    ...(can(me, "users.manage") ? [{ href: "/team", label: "Team", icon: "team" }] : []),
    ...(can(me, "organisation.manage")
      ? [{ href: "/organisation", label: "Academy", icon: "academy" }]
      : []),
    ...(can(me, "billing.manage") ? [{ href: "/billing", label: "Billing", icon: "billing" }] : []),
    // Whoever runs the academy without handling the money still needs the figure they are billed on.
    ...(!can(me, "billing.manage") && can(me, "dashboard.tenant")
      ? [{ href: "/billing/usage", label: "Usage", icon: "usage" }]
      : []),
    ...(can(me, "settings.manage")
      ? [{ href: "/settings", label: "Settings", icon: "settings" }]
      : []),
  ];

  return (
    <div className="flex min-h-svh flex-col md:flex-row">
      <AppNav
        items={items}
        tenantName={me.tenant.name}
        userName={me.name}
        footer={
          <form action="/sign-out" method="post">
            <Button type="submit" variant="ghost" size="sm">
              Sign out
            </Button>
          </form>
        }
      />
      <main className="min-w-0 flex-1">
        <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">{children}</div>
      </main>
    </div>
  );
}
