import type { Metadata } from "next";
import Link from "next/link";

import { PageHeader } from "@/components/app/page-header";
import { ProvenanceChip } from "@/components/app/provenance-chip";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type Paginated } from "@/lib/api";
import { formatLocalDateShort } from "@/lib/time";
import { getLocalisation } from "@/lib/i18n/server";
import { getMe, getTerms } from "@/lib/me";
import { can } from "@/lib/permissions";
import type { Batch } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  return { title: (await getTerms()).batch.plural };
}

export default async function BatchesPage() {
  const [batches, terms, me, { t }] = await Promise.all([
    api<Paginated<Batch>>("batches"),
    getTerms(),
    getMe(),
    getLocalisation(),
  ]);

  return (
    <>
      <PageHeader
        title={terms.batch.plural}
        description={t.batches.blurb}
        actions={
          <>
            {can(me, "courses.manage") && (
              <Button asChild variant="outline" size="sm">
                <Link href="/courses">{terms.course.plural}</Link>
              </Button>
            )}
            {can(me, "batches.manage") && (
              <Button asChild size="sm">
                <Link href="/batches/new">New {terms.batch.singular.toLowerCase()}</Link>
              </Button>
            )}
          </>
        }
      />

      <Card className="py-0">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead className="ps-4">{terms.batch.singular}</TableHead>
              <TableHead>{t.common.location}</TableHead>
              <TableHead>{t.common.clock}</TableHead>
              <TableHead>{t.common.runs}</TableHead>
              <TableHead>{t.common.status}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {batches.data.length === 0 && (
              <TableRow>
                <TableCell colSpan={5} className="py-10 text-center text-muted-foreground">
                  No batches you can see yet.
                </TableCell>
              </TableRow>
            )}
            {batches.data.map((batch) => (
              <TableRow key={batch.id}>
                <TableCell className="ps-4">
                  <Link href={`/batches/${batch.id}`} className="font-medium hover:underline">
                    {batch.name}
                  </Link>
                  {batch.course && <div className="text-xs text-muted-foreground">{batch.course.name}</div>}
                </TableCell>
                <TableCell className="text-muted-foreground">{batch.branch?.name ?? "—"}</TableCell>
                <TableCell>
                  <ProvenanceChip
                    value={batch.timezone}
                    inherited={batch.timezone_source === "inherited from branch"}
                    inheritedFrom={batch.branch?.name}
                    setOn="this batch"
                  />
                </TableCell>
                <TableCell className="text-xs">
                  {formatLocalDateShort(batch.runs.starts_on)} →{" "}
                  {batch.runs.ends_on ? formatLocalDateShort(batch.runs.ends_on) : "open"}
                </TableCell>
                <TableCell>
                  <Badge variant="secondary">{batch.status}</Badge>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </Card>
    </>
  );
}
