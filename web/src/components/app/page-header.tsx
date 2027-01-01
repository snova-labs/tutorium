export function PageHeader({
  title,
  description,
  actions,
}: {
  title: string;
  description?: string;
  actions?: React.ReactNode;
}) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
      <div>
        {/* dir="auto" throughout: a heading is as often "Reports: Sample Class" as it is one of
            our own sentences, and the academy's word for a thing may be in another script than
            the interface. Each string is then laid out in the direction it is actually written
            in, rather than the direction of whatever surrounds it. */}
        <h1 dir="auto" className="text-xl font-semibold tracking-tight">
          {title}
        </h1>
        {description && (
          <p dir="auto" className="mt-1 text-sm text-muted-foreground">
            {description}
          </p>
        )}
      </div>
      {actions && <div className="flex gap-2">{actions}</div>}
    </div>
  );
}
