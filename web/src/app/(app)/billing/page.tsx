import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";

import { CollectionForm, ConvertTrialForm, PaymentMethodButton } from "@/app/(app)/billing/billing-forms";
import { PageHeader } from "@/components/app/page-header";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { api } from "@/lib/api";
import { getLocalisation } from "@/lib/i18n/server";
import { getMe } from "@/lib/me";
import { can } from "@/lib/permissions";
import { formatLocalDateShort } from "@/lib/time";
import type { Billing } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getLocalisation();

  return { title: t.titles.billing };
}

export default async function BillingPage() {
  if (!can(await getMe(), "billing.manage")) {
    notFound();
  }

  const { t } = await getLocalisation();
  const { data: billing } = await api<{ data: Billing }>("billing");
  const method = billing.payment_method;

  return (
    <>
      <PageHeader title={t.billing.title} description={t.billing.blurb} />

      {billing.trial && (
        <Card className="mb-6">
          <CardHeader>
            <CardTitle>{billing.trial.ended ? "Your trial has ended" : "Choose a plan"}</CardTitle>
            <CardDescription>
              {billing.trial.ended
                ? "The account is read-only until a plan starts. Nothing has been deleted."
                : billing.trial.ends_on
                  ? `The trial runs until ${formatLocalDateShort(billing.trial.ends_on)}.`
                  : "The trial has no end date set."}
            </CardDescription>
          </CardHeader>
          <CardContent>
            <ConvertTrialForm billing={billing} />
          </CardContent>
        </Card>
      )}

      <div className="grid gap-6 md:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>{t.billing.billedFor}</CardTitle>
            <CardDescription>
              The live count this period, how it is counted, and every invoice with the day its figure came from.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Button asChild size="sm" variant="outline">
              <Link href="/billing/usage">{t.billing.usageAndInvoices}</Link>
            </Button>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{t.billing.plan}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <div className="flex items-center gap-2">
              <span className="font-medium">{billing.plan.current ?? "No plan yet"}</span>
              {billing.plan.status && <Badge variant="secondary">{billing.plan.status}</Badge>}
            </div>
            {billing.plan.changing_to && (
              <p className="text-muted-foreground">
                Moving to {billing.plan.changing_to} on {billing.plan.changing_on}.
              </p>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{t.billing.paymentMethod}</CardTitle>
            <CardDescription>{method.summary}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            {method.needs_attention && (
              <Alert variant="warn">
                <AlertTitle>{t.billing.cannotCollect}</AlertTitle>
                <AlertDescription>{t.billing.cannotCollectHelp}</AlertDescription>
              </Alert>
            )}
            {method.card_available && <PaymentMethodButton hasCard={method.card !== null} />}
            {(method.card_available || method.collection === "card") && <CollectionForm billing={billing} />}
          </CardContent>
        </Card>
      </div>

      <Card className="mt-6">
        <CardHeader>
          <CardTitle>{t.billing.closing}</CardTitle>
          <CardDescription>
            What cancelling does to your data, and on which dates. Reading it changes nothing.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <Button asChild size="sm" variant="outline">
            <Link href="/billing/cancel">{t.billing.cancelSubscription}</Link>
          </Button>
        </CardContent>
      </Card>
    </>
  );
}
