import type { Metadata } from "next";
import Link from "next/link";

import { PageHeader } from "@/components/app/page-header";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api, type PaginatedWithColumns } from "@/lib/api";
import { chosenColumns, LEARNER_CELLS } from "@/lib/learner-cells";
import { getLocalisation } from "@/lib/i18n/server";
import { getMe, getTerms } from "@/lib/me";
import { can } from "@/lib/permissions";
import type { Learner } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  return { title: (await getTerms()).learner.plural };
}

export default async function LearnersPage({ searchParams }: PageProps<"/learners">) {
  const params = await searchParams;
  const q = typeof params.q === "string" ? params.q : "";
  const page = typeof params.page === "string" ? Number(params.page) || 1 : 1;
  const askedColumns = params.columns;

  const [me, terms, { t }, learners] = await Promise.all([
    getMe(),
    getTerms(),
    getLocalisation(),
    api<PaginatedWithColumns<Learner>>("learners", { query: { q, page } }),
  ]);

  const lastPage = learners.meta?.last_page ?? 1;
  const columns = chosenColumns(learners.columns, learners.default_columns, askedColumns);

  // The file is built from exactly this query string, so what downloads is what is on screen.
  const exportQuery = new URLSearchParams();
  if (q) exportQuery.set("q", q);
  for (const key of columns) exportQuery.append("columns[]", key);
  const exportHref = `/learners/export?${exportQuery.toString()}`;

  return (
    <>
      <PageHeader
        title={terms.learner.plural}
        description={learners.meta ? `${learners.meta.total} on file` : undefined}
        actions={
          <>
            {can(me, "data.export") && (
              <Button asChild variant="outline">
                {/* A route handler, not a page: a plain link, so the browser saves the file. */}
                <a href={exportHref}>{t.common.export}</a>
              </Button>
            )}
            {can(me, "learners.create") && (
              <>
                <Button asChild variant="outline">
                  <Link href="/learners/import">{t.common.import}</Link>
                </Button>
                <Button asChild>
                  <Link href="/learners/new">{t.common.addThing(terms.learner.singular.toLowerCase())}</Link>
                </Button>
              </>
            )}
          </>
        }
      />

      {/* One form for both: the search and the columns are what the export is built from, so
          they are applied together and end up in one query string. */}
      <form className="mb-4 flex flex-wrap items-start gap-3" role="search">
        <Input
          name="q"
          defaultValue={q}
          placeholder={t.common.searchByNameOrNumber}
          aria-label={t.common.searchThing(terms.learner.plural.toLowerCase())}
          className="max-w-sm"
        />

        <details className="rounded-md border bg-card px-3 py-2 text-sm">
          <summary className="cursor-pointer select-none">{t.common.columns}</summary>
          <fieldset className="mt-3 grid gap-2 sm:grid-cols-2">
            <legend className="sr-only">{t.common.columnsToShow}</legend>
            {Object.entries(learners.columns).map(([key, heading]) => (
              <label key={key} className="flex items-center gap-2">
                <input
                  type="checkbox"
                  name="columns"
                  value={key}
                  defaultChecked={columns.includes(key)}
                  className="size-4 rounded border-input"
                />
                {heading}
              </label>
            ))}
          </fieldset>
        </details>

        <Button type="submit" variant="outline">
          Apply
        </Button>
      </form>

      <Card className="py-0">
        <Table>
          <TableHeader>
            <TableRow>
              {columns.map((key, index) => (
                <TableHead key={key} className={index === 0 ? "ps-4" : undefined}>
                  {learners.columns[key]}
                </TableHead>
              ))}
            </TableRow>
          </TableHeader>
          <TableBody>
            {learners.data.length === 0 && (
              <TableRow>
                <TableCell colSpan={columns.length} className="py-10 text-center text-muted-foreground">
                  {q ? `Nobody matches “${q}”.` : "No learners yet. Add one, or import a spreadsheet."}
                </TableCell>
              </TableRow>
            )}
            {learners.data.map((learner) => (
              <TableRow key={learner.id}>
                {columns.map((key, index) => (
                  <TableCell key={key} className={index === 0 ? "ps-4" : undefined}>
                    {LEARNER_CELLS[key]?.(learner) ?? "—"}
                  </TableCell>
                ))}
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </Card>

      {lastPage > 1 && (
        <nav aria-label={t.common.pages} className="mt-4 flex items-center justify-between text-sm">
          <span className="text-muted-foreground">
            Page {page} of {lastPage}
          </span>
          <div className="flex gap-2">
            {page > 1 && (
              <Button asChild variant="outline" size="sm">
                <Link href={{ pathname: "/learners", query: { q, page: page - 1 } }}>{t.common.previous}</Link>
              </Button>
            )}
            {page < lastPage && (
              <Button asChild variant="outline" size="sm">
                <Link href={{ pathname: "/learners", query: { q, page: page + 1 } }}>{t.common.next}</Link>
              </Button>
            )}
          </div>
        </nav>
      )}
    </>
  );
}
