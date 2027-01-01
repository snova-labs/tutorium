import type { Metadata } from "next";

import { ImportWizard } from "@/app/(app)/learners/import/import-wizard";
import { PageHeader } from "@/components/app/page-header";
import { getLocalisation } from "@/lib/i18n/server";
import { getTerms } from "@/lib/me";

export async function generateMetadata(): Promise<Metadata> {
  const [terms, { t }] = await Promise.all([getTerms(), getLocalisation()]);

  return { title: t.importWizard.pageTitle(terms.learner.plural.toLowerCase()) };
}

export default async function ImportPage() {
  const [terms, { t }] = await Promise.all([getTerms(), getLocalisation()]);
  const noun = terms.learner.plural.toLowerCase();

  return (
    <>
      <PageHeader title={t.importWizard.pageTitle(noun)} description={t.importWizard.pageBlurb(terms.learner.plural, terms.guardian.singular.toLowerCase())} />
      <ImportWizard learnerNoun={noun} />
    </>
  );
}
