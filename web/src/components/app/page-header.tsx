export function PageHeader({
  title,
  description,
  secondary,
  actions,
}: {
  title: string;
  description?: string;
  /**
   * A second line under the description, for a reading of the same thing rather than more of it:
   * the academy's second calendar (SL-511). Its own line because the description is already long
   * on some pages, and appending to it crowds the actions beside the heading.
   */
  secondary?: string | null;
  actions?: React.ReactNode;
}) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
        {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
        {secondary && <p className="mt-0.5 text-sm text-muted-foreground/80">{secondary}</p>}
      </div>
      {actions && <div className="flex gap-2">{actions}</div>}
    </div>
  );
}
