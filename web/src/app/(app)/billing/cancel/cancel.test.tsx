import { render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

import { CancelForm } from "@/app/(app)/billing/cancel/cancel-forms";
import { cancelSubscription } from "@/app/(app)/billing/actions";
import type { CancellationTerms } from "@/lib/types";

vi.mock("@/app/(app)/billing/actions", async () => {
  const actual = await vi.importActual<typeof import("@/app/(app)/billing/actions")>(
    "@/app/(app)/billing/actions",
  );

  return { ...actual, resumeSubscription: vi.fn() };
});

const terms: CancellationTerms = {
  already_requested: false,
  service_ends_on: "2027-01-31",
  read_only_from: "2027-02-01",
  deleted_on: "2027-03-03",
  retention_days: 30,
  final_invoice_period: "2027-01-01 to 2027-01-31",
  what_happens: ["Everything keeps working until 2027-01-31.", "From 2027-02-01 it is read-only."],
  taking_your_data: "Ask us for a full export at any time up to 2027-03-03.",
  undo: "You can undo this yourself until 2027-01-31.",
};

describe("the confirmation step", () => {
  it("asks for the date service ends, so the dates cannot go unread", () => {
    render(<CancelForm terms={terms} />);

    expect(screen.getByLabelText(/Type 2027-01-31 to confirm/)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Cancel my subscription/ })).toBeInTheDocument();
  });

  it("carries the expected date with the form, so a stale page cannot confirm", () => {
    const { container } = render(<CancelForm terms={terms} />);

    const hidden = container.querySelector('input[name="service_ends_on"]');
    expect(hidden).toHaveValue("2027-01-31");
  });
});

describe("cancelSubscription", () => {
  function form(values: Record<string, string>): FormData {
    const data = new FormData();
    Object.entries(values).forEach(([key, value]) => data.append(key, value));

    return data;
  }

  it("refuses a confirmation that does not match the date on screen", async () => {
    const state = await cancelSubscription({}, form({ confirm_date: "2027-01-30", service_ends_on: "2027-01-31" }));

    expect(state.error).toContain("2027-01-31");
  });

  it("refuses an empty confirmation", async () => {
    const state = await cancelSubscription({}, form({ confirm_date: "", service_ends_on: "2027-01-31" }));

    expect(state.error).toBeDefined();
  });
});
