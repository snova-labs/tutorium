import { notFound } from "next/navigation";

import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { isApiError } from "@/lib/api-error";
import { portalApi } from "@/lib/portal/api";
import type { PortalEnrollmentDetail, PortalLearnerDetail } from "@/lib/portal/types";
import {
  attendanceCaveats,
  attendanceDetail,
  attendanceFigure,
  gradesCaveats,
  gradesDetail,
  gradesFigure,
  periodName,
} from "@/lib/portal/wording";
import { formatLocalDateShort, formatLocalRange } from "@/lib/time";
import { defaultLocalisation } from "@/lib/i18n";

export default async function PortalLearnerPage({ params }: { params: Promise<{ learner: string }> }) {
  const { t } = defaultLocalisation;
  const { learner } = await params;

  let detail: PortalLearnerDetail;

  try {
    detail = (await portalApi<{ data: PortalLearnerDetail }>(`learners/${learner}`)).data;
  } catch (error) {
    if (isApiError(error) && error.status === 404) {
      notFound();
    }

    throw error;
  }

  return (
    <div className="space-y-4">
      <div>
        <h1 className="text-xl font-semibold">{detail.learner.name}</h1>
        {detail.learner.number && (
          <p className="text-sm text-muted-foreground">No. {detail.learner.number}</p>
        )}
      </div>

      {detail.enrollments.length === 0 && (
        <Card>
          <CardContent className="pt-6 text-sm text-muted-foreground">{t.portal.noClasses}</CardContent>
        </Card>
      )}

      {detail.enrollments.map((enrollment) => (
        <Enrollment key={enrollment.id} enrollment={enrollment} showsGrades={detail.shows_grades} />
      ))}
    </div>
  );
}

async function Enrollment({
  enrollment,
  showsGrades,
}: {
  enrollment: PortalEnrollmentDetail;
  showsGrades: boolean;
}) {
  const { attendance, grades, period } = enrollment;
  const { t } = defaultLocalisation;

  return (
    <Card>
      <CardHeader>
        <CardTitle>{enrollment.batch ?? "—"}</CardTitle>
        <CardDescription>
          {enrollment.course}
          {period && (
            <>
              {enrollment.course ? " · " : ""}
              {periodName(period.label) && `${periodName(period.label)}, `}
              {formatLocalRange(period.starts_local_date, period.ends_local_date)}
            </>
          )}
        </CardDescription>
      </CardHeader>

      <CardContent className="space-y-5 text-sm">
        <section>
          <h2 className="mb-1 font-medium">{t.portal.attendance}</h2>
          {attendance === null ? (
            <p className="text-muted-foreground">{t.portal.noPeriod}</p>
          ) : (
            <>
              <p>
                <span className="text-lg font-semibold">{attendanceFigure(attendance)}</span>{" "}
                <span className="text-muted-foreground">{attendanceDetail(attendance)}</span>
              </p>
              {attendanceCaveats(attendance).map((caveat) => (
                <p key={caveat} className="text-muted-foreground">
                  {caveat}
                </p>
              ))}
            </>
          )}
        </section>

        {showsGrades && (
          <section>
            <h2 className="mb-1 font-medium">{t.portal.marks}</h2>
            {grades === null ? (
              <p className="text-muted-foreground">{t.portal.nothingMarked}</p>
            ) : (
              <>
                <p>
                  <span className="text-lg font-semibold">{gradesFigure(grades)}</span>{" "}
                  <span className="text-muted-foreground">{gradesDetail(grades)}</span>
                </p>
                {gradesCaveats(grades).map((caveat) => (
                  <p key={caveat} className="text-muted-foreground">
                    {caveat}
                  </p>
                ))}
              </>
            )}
          </section>
        )}

        <section>
          <h2 className="mb-1 font-medium">{t.portal.nextClasses}</h2>
          {enrollment.next_sessions.length === 0 ? (
            <p className="text-muted-foreground">{t.portal.nothingScheduled}</p>
          ) : (
            <ul className="space-y-1">
              {enrollment.next_sessions.map((session) => (
                <li key={`${session.date}-${session.starts_at}`} className="flex items-center gap-2">
                  <span>{formatLocalDateShort(session.date)}</span>
                  {session.starts_at && (
                    <span className="text-muted-foreground">{session.starts_at.slice(0, 5)}</span>
                  )}
                  {session.status !== "scheduled" && <Badge variant="outline">{session.status}</Badge>}
                </li>
              ))}
            </ul>
          )}
        </section>
      </CardContent>
    </Card>
  );
}
