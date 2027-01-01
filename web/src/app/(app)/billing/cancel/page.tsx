import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";

import { CancelForm, ResumeForm } from "@/app/(app)/billing/cancel/cancel-forms";
import { PageHeader } from "@/components/app/page-header";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { api } from "@/lib/api";
import { getLocalisation } from "@/lib/i18n/server";
import { getMe } from "@/lib/me";
import { can } from "@/lib/permissions";
import { formatLocalDateShort, withReadableDates } from "@/lib/time";
import type { CancellationTerms } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getLocalisation();

  return { title: t.titles.cancel };
}

/**
 * The dates come from the API, which builds them from the same object the confirmation returns.
 * Nothing on this page is computed here: a screen that worked out its own deletion date could
 * disagree with the one the system enforces, which is the whole failure this slice exists to
 * prevent (SL-409).
 */
export default async function CancelPage() {
  if (!can(await getMe(), "billing.manage")) {
    notFound();
  }

  const { t } = await getLocalisation();
  const { data: terms } = await api<{ data: CancellationTerms }>("billing/cancellation");

  return (
    <>
      <PageHeader
        title={t.cancel.title}
        description={t.cancel.blurb}
      />

      {terms.already_requested && (
        <Alert className="mb-6">
          <AlertTitle>{t.cancel.alreadyAsked}</AlertTitle>
          <AlertDescription className="space-y-3">
            <p>{withReadableDates(terms.undo)}</p>
            <ResumeForm />
          </AlertDescription>
        </Alert>
      )}

      <Card className="mb-6">
        <CardHeader>
          <CardTitle>{t.cancel.whatHappens}</CardTitle>
        </CardHeader>
        <CardContent>
          <ol className="space-y-4">
            {terms.what_happens.map((step, index) => (
              <li key={step} className="flex gap-3">
                <span
                  aria-hidden
                  className="bg-muted text-muted-foreground flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-medium"
                >
                  {index + 1}
                </span>
                <p className="text-sm">{withReadableDates(step)}</p>
              </li>
            ))}
          </ol>
        </CardContent>
      </Card>

      <div className="mb-6 grid gap-6 md:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>{t.cancel.takingData}</CardTitle>
          </CardHeader>
          <CardContent className="text-sm">
            <p>{withReadableDates(terms.taking_your_data)}</p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{terms.final_invoice_period ? "One more invoice" : "Nothing further to pay"}</CardTitle>
          </CardHeader>
          <CardContent className="text-sm">
            <p>
              {terms.final_invoice_period
                ? `You will still be invoiced for ${withReadableDates(terms.final_invoice_period)}, the period you are already using.`
                : "Everything up to the end of this period is already invoiced. Cancelling adds nothing."}
            </p>
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader>
          <CardTitle>
            Confirm — your academy stops working on {formatLocalDateShort(terms.service_ends_on)}
          </CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          <p className="text-muted-foreground text-sm">{withReadableDates(terms.undo)}</p>
          <CancelForm terms={terms} />
          <Button asChild variant="ghost" size="sm">
            <Link href="/billing">{t.cancel.goBack}</Link>
          </Button>
        </CardContent>
      </Card>
    </>
  );
}
