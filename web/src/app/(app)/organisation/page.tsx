import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";

import { BrandForm, LogoField } from "@/app/(app)/organisation/brand-form";
import { ActionButton } from "@/app/(app)/settings/action-button";
import { PageHeader } from "@/components/app/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type Paginated } from "@/lib/api";
import { getLocalisation } from "@/lib/i18n/server";
import { getMe, getTerms } from "@/lib/me";
import { archiveLocation, reopenLocation } from "@/app/(app)/organisation/actions";
import { localeSummary } from "@/lib/organisation";
import { can } from "@/lib/permissions";
import type { Branch, Brand } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getLocalisation();

  return { title: t.titles.yourAcademy };
}

export default async function OrganisationPage({ searchParams }: PageProps<"/organisation">) {
  const [me, terms, { t }] = await Promise.all([getMe(), getTerms(), getLocalisation()]);

  if (!can(me, "organisation.manage")) {
    redirect("/");
  }

  const [brands, branches] = await Promise.all([
    api<Paginated<Brand>>("brands"),
    api<Paginated<Branch>>("branches"),
  ]);

  const brand = brands.data[0] ?? null;
  const added = (await searchParams).added === "1";

  return (
    <>
      <PageHeader
        title={t.organisation.title}
        description={t.organisation.blurb}
      />

      {added && (
        <Alert className="mb-6">
          <AlertDescription>{t.organisation.locationAdded}</AlertDescription>
        </Alert>
      )}

      <div className="space-y-6">
        <Card>
          <CardHeader>
            <CardTitle>{t.organisation.yourDetails}</CardTitle>
            <CardDescription>
              What a guardian sees at the top of a report, and who their reply goes to.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <BrandForm brand={brand} academyName={me.tenant.name} guardianNoun={terms.guardian.singular} />
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{t.organisation.logo}</CardTitle>
            <CardDescription>{t.organisation.logoBlurb}</CardDescription>
          </CardHeader>
          <CardContent>
            <LogoField brand={brand} />
          </CardContent>
        </Card>

        <Card className="py-0">
          <CardHeader className="pt-6">
            <CardTitle>{t.organisation.locations}</CardTitle>
            <CardDescription>
              A location&apos;s timezone and week decide how everything taught there is scheduled. Add one for each place you
              teach, including online.
            </CardDescription>
          </CardHeader>
          <CardContent className="px-0 pb-0">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead className="ps-6">{t.common.location}</TableHead>
                  <TableHead>{t.organisation.columnTimeAndWeek}</TableHead>
                  <TableHead className="pe-6 text-end">&nbsp;</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {branches.data.length === 0 && (
                  <TableRow>
                    <TableCell colSpan={3} className="py-10 text-center text-muted-foreground">
                      No locations yet. {brand ? "Add your first one." : "Save your details above first."}
                    </TableCell>
                  </TableRow>
                )}
                {branches.data.map((branch) => (
                  <TableRow key={branch.id}>
                    <TableCell className="ps-6">
                      <div className="font-medium">
                        <Link href={`/organisation/locations/${branch.id}`} className="hover:underline">
                          {branch.name}
                        </Link>
                        {branch.is_active === false && (
                          <Badge variant="outline" className="ms-2">
                            Archived
                          </Badge>
                        )}
                      </div>
                      <div className="font-mono text-xs text-muted-foreground">{branch.code}</div>
                    </TableCell>
                    <TableCell className="text-sm text-muted-foreground">{localeSummary(branch)}</TableCell>
                    <TableCell className="pe-6 text-end">
                      {branch.is_active === false ? (
                        <ActionButton size="sm" variant="outline" run={reopenLocation.bind(null, branch.id)}>
                          Reopen
                        </ActionButton>
                      ) : (
                        <ActionButton
                          size="sm"
                          variant="ghost"
                          run={archiveLocation.bind(null, branch.id)}
                          confirm={`Archive ${branch.name}? New enrollments there are blocked. Every record is kept.`}
                          pendingLabel={t.organisation.archiving}
                        >
                          Archive
                        </ActionButton>
                      )}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
            <div className="border-t px-6 py-4">
              <Button asChild size="sm" disabled={!brand}>
                <Link href="/organisation/locations/new">{t.organisation.addLocation}</Link>
              </Button>
            </div>
          </CardContent>
        </Card>
      </div>
    </>
  );
}
