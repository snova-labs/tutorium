import Link from "next/link";

import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { portalApi } from "@/lib/portal/api";
import type { PortalOverview } from "@/lib/portal/types";
import { defaultLocalisation } from "@/lib/i18n";

export default async function PortalOverviewPage() {
  const { t } = defaultLocalisation;
  const { data } = await portalApi<{ data: PortalOverview }>("me");

  if (data.learners.length === 0) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>{t.portal.nothingYet}</CardTitle>
        </CardHeader>
        <CardContent className="text-sm text-muted-foreground">
          Your academy has not linked you to anyone yet. They will be able to tell you why.
        </CardContent>
      </Card>
    );
  }

  return (
    <div className="space-y-4">
      {data.learners.map((learner) => (
        <Card key={learner.id}>
          <CardHeader>
            <CardTitle>
              <Link href={`/portal/learners/${learner.id}`} className="hover:underline">
                {learner.name}
              </Link>
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-2 text-sm">
            {learner.enrollments.length === 0 && (
              <p className="text-muted-foreground">Not in a {data.terms.batch ?? "class"} at the moment.</p>
            )}

            {learner.enrollments.map((enrollment) => (
              <div key={enrollment.id} className="flex flex-wrap items-center gap-2">
                <span className="font-medium">{enrollment.batch ?? "—"}</span>
                {enrollment.course && <span className="text-muted-foreground">{enrollment.course}</span>}
                <Badge variant={enrollment.is_current ? "secondary" : "outline"}>
                  {enrollment.status ?? "—"}
                </Badge>
              </div>
            ))}

            <Link
              href={`/portal/learners/${learner.id}`}
              className="inline-block pt-1 font-medium underline underline-offset-4"
            >
              Attendance and marks
            </Link>
          </CardContent>
        </Card>
      ))}
    </div>
  );
}
