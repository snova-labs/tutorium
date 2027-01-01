import type { Metadata } from "next";
import Link from "next/link";

import { SignInForm } from "@/app/sign-in/sign-in-form";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { defaultLocalisation } from "@/lib/i18n";

export function generateMetadata(): Metadata {
  const { t } = defaultLocalisation;

  return { title: t.titles.signIn };
}

export default function SignInPage() {
  const { t } = defaultLocalisation;

  return (
    <main className="flex flex-1 items-center justify-center p-6">
      <div className="w-full max-w-sm">
        <div className="mb-6 flex items-center gap-2">
          <span className="grid size-8 place-items-center rounded-md bg-primary text-sm font-bold text-primary-foreground">
            T
          </span>
          <span className="font-semibold">Tutorium</span>
        </div>

        <Card>
          <CardHeader>
            <CardTitle>{t.signIn.title}</CardTitle>
            <CardDescription>{t.signIn.blurb}</CardDescription>
          </CardHeader>
          <CardContent>
            <SignInForm />
          </CardContent>
        </Card>

        <p className="mt-4 text-center text-[11px] text-faint">
          Five failed attempts pause sign-in for this address for fifteen minutes.
        </p>
        <p className="mt-3 text-center text-sm text-muted-foreground">
          New to Tutorium?{" "}
          <Link href="/sign-up" className="font-medium text-foreground underline underline-offset-4">
            Start a free trial
          </Link>
        </p>
      </div>
    </main>
  );
}
