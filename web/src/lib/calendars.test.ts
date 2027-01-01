import { describe, expect, it } from "vitest";

import { secondCalendarSpan } from "@/lib/calendars";

describe("secondCalendarSpan", () => {
  const gregorianOnly = { starts_local_date: "2027-01-01", ends_local_date: "2027-01-31" };

  it("says nothing when the academy reads Gregorian only", () => {
    expect(secondCalendarSpan(gregorianOnly)).toBeNull();
    expect(secondCalendarSpan({ ...gregorianOnly, second_calendar: null })).toBeNull();
  });

  it("shows the server's phrase rather than wording one of its own", () => {
    // The report PDF prints this same string. Building it here too would let a parent's letter
    // and this screen word the same period differently.
    expect(
      secondCalendarSpan({
        ...gregorianOnly,
        second_calendar: {
          calendar: "bikram_sambat",
          label: "Bikram Sambat",
          starts: "17 Poush 2083",
          ends: "17 Magh 2083",
          starts_numeric: "2083-09-17",
          ends_numeric: "2083-10-17",
          span: "17 Poush 2083 to 17 Magh 2083 (Bikram Sambat)",
        },
      }),
    ).toBe("17 Poush 2083 to 17 Magh 2083 (Bikram Sambat)");
  });
});
