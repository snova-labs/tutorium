"use client";

import { useActionState } from "react";

import { choosePortal, portalSignIn, type PortalSignInState } from "@/app/portal/actions";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useT } from "@/lib/i18n/provider";

const initial: PortalSignInState = { step: "email", email: "" };

export function PortalSignInForm() {
  const t = useT();
  const [state, action, pending] = useActionState(portalSignIn, initial);

  if (state.step === "choose") {
    return (
      <div className="space-y-3">
        <p className="text-sm text-muted-foreground">
          Your address is linked at more than one academy. Which one?
        </p>

        {(state.choices ?? []).map((academy, index) => (
          <form key={academy} action={choosePortal}>
            <input type="hidden" name="index" value={index} />
            <Button type="submit" variant="outline" className="w-full justify-start">
              {academy}
            </Button>
          </form>
        ))}
      </div>
    );
  }

  if (state.step === "code") {
    return (
      <form action={action} className="space-y-4">
        <input type="hidden" name="email" value={state.email} />

        <p className="text-sm text-muted-foreground">{state.notice ?? "Enter the code we emailed you."}</p>

        <div className="space-y-1.5">
          <Label htmlFor="code">{t.forms.signInCode}</Label>
          <Input
            id="code"
            name="code"
            inputMode="numeric"
            autoComplete="one-time-code"
            maxLength={16}
            required
            autoFocus
            aria-invalid={state.error ? true : undefined}
          />
        </div>

        {state.error && (
          <Alert variant="destructive">
            <AlertDescription>{state.error}</AlertDescription>
          </Alert>
        )}

        <Button type="submit" className="w-full" disabled={pending}>
          {pending ? "Checking…" : "Sign in"}
        </Button>
      </form>
    );
  }

  return (
    <form action={action} className="space-y-4">
      <div className="space-y-1.5">
        <Label htmlFor="email">{t.portal.emailAddress}</Label>
        <Input
          id="email"
          name="email"
          type="email"
          autoComplete="email"
          required
          autoFocus
          defaultValue={state.email}
          aria-invalid={state.error ? true : undefined}
        />
      </div>

      {state.error && (
        <Alert variant="destructive">
          <AlertDescription>{state.error}</AlertDescription>
        </Alert>
      )}

      <Button type="submit" className="w-full" disabled={pending}>
        {pending ? "Sending…" : "Email me a code"}
      </Button>
    </form>
  );
}
