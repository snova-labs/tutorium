import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";

import { LocationForm } from "@/app/(app)/organisation/location-form";
import { PageHeader } from "@/components/app/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { api, type Paginated } from "@/lib/api";
import { getMe } from "@/lib/me";
import { can } from "@/lib/permissions";
import type { Brand } from "@/lib/types";
import { getLocalisation } from "@/lib/i18n/server";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getLocalisation();

  return { title: t.titles.addLocation };
}

export default async function NewLocationPage() {
  const { t } = await getLocalisation();
  const me = await getMe();

  if (!can(me, "organisation.manage")) {
    redirect("/");
  }

  const brands = await api<Paginated<Brand>>("brands");

  // Nothing to attach a location to yet; the details form comes first.
  if (brands.data.length === 0) {
    redirect("/organisation");
  }

  return (
    <>
      <PageHeader
        title={t.newLocation.title}
        description={t.newLocation.blurb}
        actions={
          <Button asChild variant="ghost" size="sm">
            <Link href="/organisation">{t.organisation.title}</Link>
          </Button>
        }
      />

      <Card className="max-w-2xl">
        <CardContent className="pt-6">
          <LocationForm
            brands={brands.data.map((brand) => ({ id: brand.id, name: brand.name }))}
            browserTimezone={me.timezone ?? "UTC"}
          />
        </CardContent>
      </Card>
    </>
  );
}
