import Link from "next/link";
import type { ReactNode } from "react";

import { Badge } from "@/components/ui/badge";
import type { Learner } from "@/lib/types";

/**
 * How each column of the learner list is drawn.
 *
 * The columns themselves — which exist, what they are called, what order they come in — are the
 * API's catalogue, published with the list. This map only says how to draw one, because a cell
 * on screen is a link and a badge where the same cell in a CSV is text. A key the catalogue
 * publishes and this map has not learned yet draws as a dash rather than breaking the table.
 */
export const LEARNER_CELLS: Record<string, (learner: Learner) => ReactNode> = {
  number: (learner) => <span className="font-mono text-xs">{learner.number}</span>,
  name: (learner) => (
    <>
      <Link href={`/learners/${learner.id}`} className="font-medium hover:underline">
        {learner.name.display}
      </Link>
      {learner.name.preferred && learner.name.preferred !== learner.name.legal && (
        <div className="text-xs text-muted-foreground">{learner.name.legal}</div>
      )}
    </>
  ),
  legal_name: (learner) => learner.name.legal,
  date_of_birth: (learner) => learner.date_of_birth ?? "—",
  email: (learner) => learner.contact?.email ?? "—",
  phone: (learner) => learner.contact?.phone ?? "—",
  guardian: (learner) => learner.guardians?.[0]?.name ?? "—",
  guardian_email: (learner) => learner.guardians?.[0]?.email ?? "—",
  status: (learner) => <Badge variant="secondary">{learner.status.name ?? "—"}</Badge>,
  status_changed_on: (learner) => learner.status.changed_on ?? "—",
  country: (learner) => learner.country ?? "—",
  home_timezone: (learner) => learner.home_timezone ?? "—",
};

/** The columns to show: the ones chosen, in catalogue order, else the list's own default. */
export function chosenColumns(
  catalogue: Record<string, string>,
  defaults: string[],
  chosen: string | string[] | undefined,
): string[] {
  const asked = chosen === undefined ? [] : Array.isArray(chosen) ? chosen : [chosen];

  if (asked.length === 0) {
    return defaults;
  }

  // Catalogue order, not the order they arrived in: the file the API builds is ordered that way
  // too, and a table whose columns did not match it would make the export look wrong.
  return Object.keys(catalogue).filter((key) => asked.includes(key));
}
