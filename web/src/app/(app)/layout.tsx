import { AppNav, type NavItem } from "@/components/app/app-nav";
import { Button } from "@/components/ui/button";
import { LocaleProvider } from "@/lib/i18n/provider";
import { getLocalisation } from "@/lib/i18n/server";
import { getMe, getTerms } from "@/lib/me";
import { can } from "@/lib/permissions";

export default async function AppLayout({ children }: LayoutProps<"/">) {
  const [me, terms, localisation] = await Promise.all([getMe(), getTerms(), getLocalisation()]);
  const { t, locale, direction } = localisation;

  const items: NavItem[] = [
    { href: "/", label: t.nav.home, icon: "home" },
    ...(can(me, "learners.view")
      ? [{ href: "/learners", label: terms.learner.plural, icon: "learners" }]
      : []),
    { href: "/batches", label: terms.batch.plural, icon: "batches" },
    ...(can(me, "reports.view_archive")
      ? [{ href: "/reports", label: t.nav.reports, icon: "reports" }]
      : []),
    ...(can(me, "users.manage") ? [{ href: "/team", label: t.nav.team, icon: "team" }] : []),
    ...(can(me, "organisation.manage")
      ? [{ href: "/organisation", label: t.nav.academy, icon: "academy" }]
      : []),
    ...(can(me, "billing.manage") ? [{ href: "/billing", label: t.nav.billing, icon: "billing" }] : []),
    // Whoever runs the academy without handling the money still needs the figure they are billed on.
    ...(!can(me, "billing.manage") && can(me, "dashboard.tenant")
      ? [{ href: "/billing/usage", label: t.nav.usage, icon: "usage" }]
      : []),
    ...(can(me, "settings.manage")
      ? [{ href: "/settings", label: t.nav.settings, icon: "settings" }]
      : []),
  ];

  return (
    // Only the plain fields: `t` holds functions, and a function cannot cross into a client
    // component — React has nothing to serialise it as, so the page fails to render.
    <LocaleProvider value={{ locale, direction }}>
      {/* lang and dir sit here rather than on <html>: see lib/i18n/locales.ts for why. */}
      <div lang={locale} dir={direction} className="flex min-h-svh flex-col md:flex-row">
        <AppNav
          items={items}
          tenantName={me.tenant.name}
          userName={me.name}
          footer={
            <form action="/sign-out" method="post">
              <Button type="submit" variant="ghost" size="sm">
                {t.nav.signOut}
              </Button>
            </form>
          }
        />
        <main className="min-w-0 flex-1">
          <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">{children}</div>
        </main>
      </div>
    </LocaleProvider>
  );
}
