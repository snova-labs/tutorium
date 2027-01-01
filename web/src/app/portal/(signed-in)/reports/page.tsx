import type { Metadata } from "next";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { portalApi } from "@/lib/portal/api";
import { readablePeriod } from "@/lib/portal/wording";
import type { PortalReport } from "@/lib/portal/types";
import { formatLocalDateShort } from "@/lib/time";
import { defaultLocalisation } from "@/lib/i18n";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = defaultLocalisation;

  return { title: t.titles.reports };
}

export default async function PortalReportsPage() {
  const { t } = defaultLocalisation;
  const { data } = await portalApi<{ data: PortalReport[] }>("reports");

  if (data.length === 0) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>{t.portal.noReports}</CardTitle>
        </CardHeader>
        <CardContent className="text-sm text-muted-foreground">
          Reports appear here once your academy has sent them. You will get them by email too.
        </CardContent>
      </Card>
    );
  }

  return (
    <div className="space-y-3">
      {data.map((report) => (
        <Card key={report.id}>
          <CardContent className="flex flex-wrap items-center gap-x-4 gap-y-1 pt-6 text-sm">
            <div className="min-w-0 flex-1">
              <p className="font-medium">
                {report.learner ?? "—"}
                {report.period !== null && (
                  <span className="text-muted-foreground"> · {readablePeriod(report.period)}</span>
                )}
              </p>
              <p className="text-muted-foreground">
                {report.batch} · sent {formatLocalDateShort(report.generated_at.slice(0, 10))}
              </p>
            </div>

            <a
              href={`/portal/reports/${report.id}/download`}
              className="font-medium underline underline-offset-4"
            >
              Open PDF
            </a>
          </CardContent>
        </Card>
      ))}
    </div>
  );
}
