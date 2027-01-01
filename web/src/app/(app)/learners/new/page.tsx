import type { Metadata } from "next";

import { NewLearnerForm } from "@/app/(app)/learners/new/new-learner-form";
import { PageHeader } from "@/components/app/page-header";
import { getLocalisation } from "@/lib/i18n/server";
import { getTerms } from "@/lib/me";

export async function generateMetadata(): Promise<Metadata> {
  const [terms, { t }] = await Promise.all([getTerms(), getLocalisation()]);

  return { title: t.common.addThing(terms.learner.singular.toLowerCase()) };
}

export default async function NewLearnerPage() {
  const [terms, { t }] = await Promise.all([getTerms(), getLocalisation()]);
  return (
    <>
      <PageHeader title={t.common.addThing(terms.learner.singular.toLowerCase())} description={t.newLearner.blurb} />
      <NewLearnerForm learnerNoun={terms.learner.singular} guardianNoun={terms.guardian.singular} />
    </>
  );
}
