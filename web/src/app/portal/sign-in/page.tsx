import type { Metadata } from "next";

import { PortalSignInForm } from "@/app/portal/sign-in/sign-in-form";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";

export const metadata: Metadata = { title: "Sign in" };

export default function PortalSignInPage() {
  return (
    <main className="flex flex-1 items-center justify-center p-6">
      <div className="w-full max-w-sm">
        <Card>
          <CardHeader>
            <CardTitle>Your academy</CardTitle>
            <CardDescription>
              Enter the email address your academy has for you. We will send you a code — there is no password
              to remember.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <PortalSignInForm />
          </CardContent>
        </Card>

        <p className="mt-4 text-center text-[11px] text-faint">
          Staff sign in at <span className="font-medium">/sign-in</span>.
        </p>
      </div>
    </main>
  );
}
