import Link from "next/link";
import { CheckCircle2, Circle } from "lucide-react";

import { PageHeader } from "@/components/app/page-header";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { ActionButton } from "@/app/(app)/settings/action-button";
import { hideSetupGuide, loadSampleData, removeSampleData } from "@/app/(app)/settings/actions";
import { api } from "@/lib/api";
import { getLocalisation } from "@/lib/i18n/server";
import { getMe, getTerms } from "@/lib/me";
import { can } from "@/lib/permissions";
import { formatLocalDateShort } from "@/lib/time";
import { stepHref } from "@/lib/settings";
import type { Onboarding } from "@/lib/types";

interface Trial {
  in_trial: boolean;
  ends_on?: string;
  days_left?: number;
  what_happens_at_the_end?: string[];
}

export default async function HomePage() {
  const [me, terms, { t }] = await Promise.all([getMe(), getTerms(), getLocalisation()]);
  const manages = can(me, "settings.manage");
  const [onboarding, trial] = await Promise.all([
    api<{ data: Onboarding }>("onboarding").then((r) => r.data),
    api<{ data: Trial }>("trial").then((r) => r.data),
  ]);

  return (
    <>
      <PageHeader title={t.home.greeting(me.name.split(" ")[0])} description={me.tenant.name} />

      {trial.in_trial && (
        <Alert className="mb-6">
          <AlertTitle>
            {t.home.trialTitle(trial.days_left ?? 0, trial.ends_on ? formatLocalDateShort(trial.ends_on) : null)}
          </AlertTitle>
          <AlertDescription>
            <ul className="list-disc ps-4">
              {trial.what_happens_at_the_end?.map((line) => <li key={line}>{line}</li>)}
            </ul>
            {can(me, "billing.manage") && (
              <Button asChild size="sm" className="mt-2">
                <Link href="/billing">{t.home.choosePlan}</Link>
              </Button>
            )}
          </AlertDescription>
        </Alert>
      )}

      {!onboarding.dismissed && !onboarding.complete && (
        <Card>
          <CardHeader>
            <CardTitle>{t.home.settingUp}</CardTitle>
            <CardDescription>
              {t.home.progress(onboarding.done, onboarding.total)}
              {onboarding.can_record_attendance && t.home.registersWork}
            </CardDescription>
          </CardHeader>
          <CardContent>
            <ol className="space-y-3">
              {onboarding.steps.map((step) => {
                // Linked whether or not it is done: the tick says it is done, and a finished step
                // is still where someone goes to change what it set.
                const href = stepHref(step.key);

                return (
                  <li key={step.key} className="flex gap-3">
                    {step.done ? (
                      <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-ok" aria-label={t.home.stepDone} />
                    ) : (
                      <Circle className="mt-0.5 size-4 shrink-0 text-faint" aria-label={t.home.stepNotDone} />
                    )}
                    {/* dir="auto": a step's title is ours, its detail is the academy's data. */}
                    <div dir="auto">
                      <div className="text-sm font-medium">
                        {href ? (
                          <Link href={href} className="hover:underline">
                            {step.title}
                          </Link>
                        ) : (
                          step.title
                        )}
                      </div>
                      <div className="text-xs text-muted-foreground">{step.detail ?? step.hint}</div>
                    </div>
                  </li>
                );
              })}
            </ol>
            {manages && (
              <div className="mt-4 flex flex-wrap gap-2">
                {onboarding.sample_data_loaded ? (
                  <ActionButton
                    size="sm"
                    variant="outline"
                    run={removeSampleData}
                    confirm={t.home.removeSampleConfirm}
                    pendingLabel={t.home.removingSample}
                  >
                    {t.home.removeSample}
                  </ActionButton>
                ) : (
                  <ActionButton size="sm" variant="outline" run={loadSampleData} pendingLabel={t.home.loadingSample}>
                    {t.home.trySample}
                  </ActionButton>
                )}
                <ActionButton size="sm" variant="ghost" run={hideSetupGuide}>
                  {t.home.hideGuide}
                </ActionButton>
              </div>
            )}
          </CardContent>
        </Card>
      )}

      <div className="mt-6 grid gap-4 sm:grid-cols-2">
        {can(me, "learners.view") && (
          <Card>
            <CardHeader>
              <CardTitle>{terms.learner.plural}</CardTitle>
              <CardDescription>{t.home.learnersBlurb}</CardDescription>
            </CardHeader>
            <CardContent className="flex gap-2">
              <Button asChild variant="outline" size="sm">
                <Link href="/learners">{t.home.open}</Link>
              </Button>
              {can(me, "learners.create") && (
                <Button asChild variant="outline" size="sm">
                  <Link href="/learners/import">{t.home.importSpreadsheet}</Link>
                </Button>
              )}
            </CardContent>
          </Card>
        )}
        <Card>
          <CardHeader>
            <CardTitle>{terms.batch.plural}</CardTitle>
            <CardDescription>{t.home.batchesBlurb(terms.session.plural.toLowerCase())}</CardDescription>
          </CardHeader>
          <CardContent>
            <Button asChild variant="outline" size="sm">
              <Link href="/batches">{t.home.open}</Link>
            </Button>
          </CardContent>
        </Card>
      </div>
    </>
  );
}
