import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { chosenColumns, LEARNER_CELLS } from "@/lib/learner-cells";
import published from "@/lib/learner-columns.generated.json";
import type { Learner } from "@/lib/types";

// The catalogue as the API publishes it, written by `php artisan platform:learner-columns`.
// Read rather than copied: a column added on the server reaches this test on its own, and the
// renderer check below fails until the interface has learned to draw it.
const catalogue: Record<string, string> = published.columns;
const defaults: string[] = published.default;

const learner: Learner = {
  id: 7,
  number: "L-0007",
  name: { legal: "Zebediah Quillfeather", preferred: "Zeb", display: "Zeb" },
  date_of_birth: "2014-03-02",
  country: "NP",
  home_timezone: "Asia/Kathmandu",
  contact: { email: "zeb@example.test", phone: "+977 1 555 0100" },
  status: { id: 1, name: "Active", reason: null, changed_on: "2026-08-01" },
  guardians: [{ id: 3, name: "Mira Quillfeather", email: "mira@example.test", phone: null }],
};

describe("chosenColumns", () => {
  it("falls back to the list's own default when nothing is chosen", () => {
    expect(chosenColumns(catalogue, defaults, undefined)).toEqual(defaults);
    expect(chosenColumns(catalogue, defaults, [])).toEqual(defaults);
  });

  it("puts the chosen columns in catalogue order, whatever order they arrived in", () => {
    // The file the API builds is ordered that way too; a table that did not match it would make
    // a correct export look wrong.
    expect(chosenColumns(catalogue, defaults, ["status", "number"])).toEqual(["number", "status"]);
  });

  it("takes a single column from the query string as one column", () => {
    expect(chosenColumns(catalogue, defaults, "email")).toEqual(["email"]);
  });

  it("ignores a column the catalogue does not publish", () => {
    expect(chosenColumns(catalogue, defaults, ["name", "national_insurance_number"])).toEqual(["name"]);
  });
});

describe("LEARNER_CELLS", () => {
  it("can draw every column the API publishes", () => {
    // The catalogue is the API's; this map only says how to draw a cell. A column published
    // without a renderer would silently show a dash in a column somebody deliberately chose.
    const missing = Object.keys(catalogue).filter((key) => !(key in LEARNER_CELLS));

    expect(missing).toEqual([]);
  });

  it("draws what the learner actually holds", () => {
    render(
      <table>
        <tbody>
          <tr>
            {Object.keys(catalogue).map((key) => (
              <td key={key}>{LEARNER_CELLS[key](learner)}</td>
            ))}
          </tr>
        </tbody>
      </table>,
    );

    expect(screen.getByText("L-0007")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Zeb" })).toHaveAttribute("href", "/learners/7");
    // The legal name shows under a preferred one, so a register can still be matched to records.
    expect(screen.getAllByText("Zebediah Quillfeather").length).toBeGreaterThan(0);
    expect(screen.getByText("Mira Quillfeather")).toBeInTheDocument();
    expect(screen.getByText("mira@example.test")).toBeInTheDocument();
    expect(screen.getByText("Active")).toBeInTheDocument();
    expect(screen.getByText("Asia/Kathmandu")).toBeInTheDocument();
  });

  it("shows a dash rather than nothing where a learner has no value", () => {
    const sparse: Learner = {
      ...learner,
      date_of_birth: null,
      country: null,
      home_timezone: null,
      contact: { email: null, phone: null },
      guardians: [],
    };

    render(<table><tbody><tr><td>{LEARNER_CELLS.guardian(sparse)}</td></tr></tbody></table>);

    expect(screen.getByText("—")).toBeInTheDocument();
  });
});
