"use client";

import { useActionState } from "react";

import { cancelSubscription, resumeSubscription, type BillingActionState } from "@/app/(app)/billing/actions";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import type { CancellationTerms } from "@/lib/types";
import { useT } from "@/lib/i18n/provider";

function Outcome({ state }: { state: BillingActionState }) {
  if (state.message) {
    return (
      <Alert className="mt-4">
        <AlertDescription>{state.message}</AlertDescription>
      </Alert>
    );
  }

  if (state.error) {
    return (
      <Alert variant="destructive" className="mt-4">
        <AlertDescription>{state.error}</AlertDescription>
      </Alert>
    );
  }

  return null;
}

export function CancelForm({ terms }: { terms: CancellationTerms }) {
  const t = useT();
  const [state, action, pending] = useActionState(cancelSubscription, {});

  return (
    <form action={action} className="space-y-4">
      <input type="hidden" name="service_ends_on" value={terms.service_ends_on} />

      <div className="space-y-2">
        <Label htmlFor="reason">{t.billingForms.whyLeaving}</Label>
        <Input id="reason" name="reason" maxLength={255} placeholder={t.billingForms.whyHelps} />
      </div>

      <div className="space-y-2">
        <Label htmlFor="confirm_date">
          Type <span className="font-mono">{terms.service_ends_on}</span> to confirm
        </Label>
        <Input id="confirm_date" name="confirm_date" autoComplete="off" placeholder={t.billingForms.datePlaceholder} required />
        <p className="text-muted-foreground text-sm">
          The date your academy stops working. Typing it is how we know you have read the dates above.
        </p>
      </div>

      <Button type="submit" variant="destructive" disabled={pending}>
        {pending ? "Cancelling…" : "Cancel my subscription"}
      </Button>

      <Outcome state={state} />
    </form>
  );
}

export function ResumeForm() {
  const [state, action, pending] = useActionState(resumeSubscription, {});

  return (
    <form action={action}>
      <Button type="submit" disabled={pending}>
        {pending ? "Undoing…" : "Keep my academy"}
      </Button>
      <Outcome state={state} />
    </form>
  );
}
