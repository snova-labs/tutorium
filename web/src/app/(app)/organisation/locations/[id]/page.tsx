import type { Metadata } from "next";
import Link from "next/link";
import { notFound, redirect } from "next/navigation";

import { removeClosure } from "@/app/(app)/organisation/actions";
import { ClosureForm } from "@/app/(app)/organisation/closures";
import { LocationForm } from "@/app/(app)/organisation/location-form";
import { ActionButton } from "@/app/(app)/settings/action-button";
import { PageHeader } from "@/components/app/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { api, type Paginated } from "@/lib/api";
import { isApiError } from "@/lib/api-error";
import { getLocalisation } from "@/lib/i18n/server";
import { getMe } from "@/lib/me";
import { can } from "@/lib/permissions";
import { formatLocalDate } from "@/lib/time";
import type { Branch, Closure } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getLocalisation();

  return { title: t.titles.location };
}

export default async function LocationPage({ params }: PageProps<"/organisation/locations/[id]">) {
  const [me, { t }] = await Promise.all([getMe(), getLocalisation()]);

  if (!can(me, "organisation.manage")) {
    redirect("/");
  }

  const { id } = await params;
  const branch = await api<{ data: Branch }>(`branches/${id}`)
    .then((response) => response.data)
    .catch((error: unknown) => {
      if (isApiError(error) && error.status === 404) {
        notFound();
      }

      throw error;
    });

  const closures = await api<Paginated<Closure>>(`branches/${branch.id}/closures`).then((r) => r.data);

  return (
    <>
      <PageHeader
        title={branch.name}
        description={t.organisation.locationBlurb}
        actions={
          <>
            {branch.is_active === false && <Badge variant="outline">{t.organisation.archived}</Badge>}
            <Button asChild variant="ghost" size="sm">
              <Link href="/organisation">{t.organisation.title}</Link>
            </Button>
          </>
        }
      />

      <div className="max-w-2xl space-y-6">
        <Card>
          <CardContent className="pt-6">
            <LocationForm brands={[]} branch={branch} browserTimezone={me.timezone ?? "UTC"} />
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{t.organisation.daysClosed}</CardTitle>
            <CardDescription>
              Sessions are not generated for these days, and generating says which days it skipped. Dates already past
              are not listed, because they change nothing from here on.
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-5">
            {closures.length === 0 ? (
              <p className="text-sm text-muted-foreground">{t.organisation.nothingClosed}</p>
            ) : (
              <ul className="divide-y rounded-lg border">
                {closures.map((closure) => (
                  <li key={closure.id} className="flex items-center justify-between gap-3 px-4 py-2.5">
                    <div>
                      <div className="text-sm font-medium">{closure.name}</div>
                      <div className="text-xs text-muted-foreground">
                        {formatLocalDate(closure.date)}
                        {!closure.blocks_sessions && " · classes still go ahead"}
                      </div>
                    </div>
                    <ActionButton
                      size="sm"
                      variant="ghost"
                      run={removeClosure.bind(null, closure.id)}
                      confirm={`Open ${branch.name} on ${formatLocalDate(closure.date)} again? Sessions already cancelled for it stay cancelled.`}
                      pendingLabel={t.organisation.removing}
                    >
                      Remove
                    </ActionButton>
                  </li>
                ))}
              </ul>
            )}

            <ClosureForm branchId={branch.id} />
          </CardContent>
        </Card>
      </div>
    </>
  );
}
