"use client";

import Link from "next/link";
import { useActionState } from "react";

import {
  commitImport,
  discardImport,
  previewImport,
  type ImportState,
} from "@/app/(app)/learners/import/actions";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useT } from "@/lib/i18n/provider";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";

/** One reducer for every step, so the preview survives a failed commit. */
async function step(state: ImportState, formData: FormData): Promise<ImportState> {
  switch (formData.get("intent")) {
    case "preview":
      return previewImport(state, formData);
    case "commit":
      return commitImport(state, formData);
    case "discard":
      return discardImport(state);
    default:
      return state;
  }
}

export function ImportWizard({ learnerNoun }: { learnerNoun: string }) {
  const t = useT();
  const [state, action, pending] = useActionState(step, { stage: "upload" } as ImportState);

  if (state.stage === "upload") {
    return (
      <Card>
        <CardHeader>
          <CardTitle>{t.importWizard.chooseFile}</CardTitle>
          <CardDescription>
            An .xlsx or .csv file, up to 5 MB and 5,000 rows. The first row names the columns.{" "}
            {/* A file download from a route handler, not a page: a plain link, so the browser saves it. */}
            {/* eslint-disable-next-line @next/next/no-html-link-for-pages */}
            <a className="underline" href="/learners/import/template">
              Download the template
            </a>
            .
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form action={action} className="flex flex-wrap items-end gap-3">
            <input type="hidden" name="intent" value="preview" />
            <div className="space-y-1.5">
              <Label htmlFor="file">{t.importWizard.spreadsheet}</Label>
              <Input id="file" name="file" type="file" accept=".xlsx,.csv" required className="max-w-sm" />
            </div>
            <Button type="submit" disabled={pending}>
              {pending ? "Checking…" : "Check the file"}
            </Button>
          </form>
          {state.error && (
            <Alert variant="destructive" className="mt-4">
              <AlertDescription>{state.error}</AlertDescription>
            </Alert>
          )}
          <p className="mt-4 text-xs text-muted-foreground">{t.importWizard.nothingAdded}</p>
        </CardContent>
      </Card>
    );
  }

  const { preview } = state;
  const totals = preview.totals;

  if (state.stage === "done") {
    return (
      <Alert>
        <AlertTitle>{preview.message}</AlertTitle>
        <AlertDescription>
          <div className="mt-2 flex gap-2">
            <Button asChild size="sm">
              <Link href="/learners">{t.importWizard.seeLearners(learnerNoun)}</Link>
            </Button>
            {preview.rejects_url && (
              <Button asChild size="sm" variant="outline">
                <a href={`/learners/import/${preview.id}/rejects`}>{t.importWizard.downloadBlocked}</a>
              </Button>
            )}
          </div>
        </AlertDescription>
      </Alert>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap gap-2 text-sm">
        <Badge variant="secondary">{preview.file}</Badge>
        <Badge variant="ok">{totals?.ready ?? 0} ready</Badge>
        <Badge variant={totals?.blocked ? "destructive" : "secondary"}>{totals?.blocked ?? 0} blocked</Badge>
        {(totals?.possible_duplicates ?? 0) > 0 && (
          <Badge variant="warn">{totals?.possible_duplicates} possible duplicates</Badge>
        )}
      </div>

      {preview.ignored_columns.length > 0 && (
        <p className="text-sm text-muted-foreground">
          Not imported, because they are not columns we recognise: {preview.ignored_columns.join(", ")}.
        </p>
      )}

      {preview.blocked.length > 0 && (
        <Card className="pb-0">
          <CardHeader>
            <CardTitle>{t.importWizard.blockedRows}</CardTitle>
            <CardDescription>
              These will not be imported. Row numbers match your spreadsheet.{" "}
              <a className="underline" href={`/learners/import/${preview.id}/rejects`}>
                Download them with the problems listed
              </a>
              , fix them, and import that file again.
            </CardDescription>
          </CardHeader>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead className="ps-6">Row</TableHead>
                <TableHead>{t.course.name}</TableHead>
                <TableHead>{t.importWizard.columnProblems}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {preview.blocked.map((row) => (
                <TableRow key={row.row}>
                  <TableCell className="ps-6 font-mono">{row.row}</TableCell>
                  <TableCell>{row.values.legal_name ?? <span className="text-faint">(no name)</span>}</TableCell>
                  <TableCell className="whitespace-normal text-bad">{row.reasons.join(" ")}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </Card>
      )}

      {preview.possible_duplicates.length > 0 && (
        <Card className="pb-0">
          <CardHeader>
            <CardTitle>{t.importWizard.possiblyOnFile}</CardTitle>
            <CardDescription>{t.importWizard.leftOutUnless}</CardDescription>
          </CardHeader>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead className="ps-6">Row</TableHead>
                <TableHead>{t.course.name}</TableHead>
                <TableHead>Why</TableHead>
                <TableHead>{t.importWizard.columnExisting}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {preview.possible_duplicates.map((row) => (
                <TableRow key={row.row}>
                  <TableCell className="ps-6 font-mono">{row.row}</TableCell>
                  <TableCell>{row.name}</TableCell>
                  <TableCell>{row.reason}</TableCell>
                  <TableCell className="font-mono text-xs">{row.matches.join(", ")}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </Card>
      )}

      {state.error && (
        <Alert variant="destructive">
          <AlertDescription>{state.error}</AlertDescription>
        </Alert>
      )}

      <form action={action} className="flex flex-wrap items-center gap-3">
        {preview.possible_duplicates.length > 0 && (
          <div className="flex items-center gap-2">
            <Checkbox id="include_possible_duplicates" name="include_possible_duplicates" />
            <Label htmlFor="include_possible_duplicates" className="text-sm text-foreground">
              Include the possible duplicates
            </Label>
          </div>
        )}
        <Button type="submit" name="intent" value="commit" disabled={pending || (totals?.ready ?? 0) === 0}>
          {pending ? "Working…" : `Import ${totals?.ready ?? 0} ready ${totals?.ready === 1 ? "row" : "rows"}`}
        </Button>
        <Button type="submit" name="intent" value="discard" variant="outline" disabled={pending}>
          Discard
        </Button>
      </form>
    </div>
  );
}
