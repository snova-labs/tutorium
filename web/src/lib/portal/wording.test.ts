import { describe, expect, it } from "vitest";

import type { PortalAttendance, PortalGrades } from "@/lib/portal/types";
import {
  attendanceCaveats,
  attendanceDetail,
  attendanceFigure,
  gradesCaveats,
  gradesDetail,
  gradesFigure,
  periodName,
  readablePeriod,
} from "@/lib/portal/wording";

const attendance = (overrides: Partial<PortalAttendance> = {}): PortalAttendance => ({
  attended: 18,
  counted: 20,
  percentage: 90,
  unmarked: 0,
  excused: 0,
  made_up: 0,
  is_complete: true,
  is_informational: false,
  ...overrides,
});

const grades = (overrides: Partial<PortalGrades> = {}): PortalGrades => ({
  percentage: 76,
  graded: 4,
  missing: 0,
  ungraded: 0,
  is_complete: true,
  explanation: null,
  ...overrides,
});

describe("attendance", () => {
  it("gives the figure and what it is out of", () => {
    expect(attendanceFigure(attendance())).toBe("90%");
    expect(attendanceDetail(attendance())).toBe("18 of 20 classes");
  });

  it("says a dash rather than a nought when nothing is counted", () => {
    // 0% reads as "attended none". Nothing to count is not the same claim.
    expect(attendanceFigure(attendance({ percentage: null, attended: 0, counted: 0 }))).toBe("—");
  });

  it("counts one class as a class", () => {
    expect(attendanceDetail(attendance({ attended: 1, counted: 1 }))).toBe("1 of 1 class");
  });

  it("says nothing extra when the figure can be read as it stands", () => {
    expect(attendanceCaveats(attendance())).toEqual([]);
  });

  it("warns that an unmarked register will move the figure", () => {
    expect(attendanceCaveats(attendance({ unmarked: 3 }))[0]).toBe(
      "3 classes not yet marked, so this may still change.",
    );
  });

  it("names an excused absence rather than leaving it to be read as a miss", () => {
    expect(attendanceCaveats(attendance({ excused: 2 }))).toContain(
      "2 excused, which does not count against this.",
    );
  });

  it("says when attendance is not required here at all", () => {
    expect(attendanceCaveats(attendance({ is_informational: true }))).toContain(
      "Attendance here is recorded for information, not required.",
    );
  });
});

describe("marks", () => {
  it("gives the figure and how much it is built on", () => {
    expect(gradesFigure(grades())).toBe("76%");
    expect(gradesDetail(grades())).toBe("4 marked");
  });

  it("names work still to be marked and work not handed in separately", () => {
    // One moves the figure later; the other is already a nought in it. A parent reading
    // "2 outstanding" could not tell which, and they are not the same conversation.
    expect(gradesDetail(grades({ graded: 4, ungraded: 2, missing: 1 }))).toBe(
      "4 marked, 2 still to be marked, 1 not handed in",
    );
  });

  it("says an unfinished figure is not the final one", () => {
    expect(gradesCaveats(grades({ is_complete: false }))).toContain(
      "Not everything is marked yet, so this is not the final figure.",
    );
  });

  it("passes on how the academy weighs its marks", () => {
    expect(gradesCaveats(grades({ explanation: "Homework counts for a quarter." }))).toContain(
      "Homework counts for a quarter.",
    );
  });

  it("stays quiet when there is nothing to explain", () => {
    expect(gradesCaveats(grades())).toEqual([]);
  });
});

describe("period names", () => {
  it("keeps a name an academy chose", () => {
    expect(periodName("Autumn term")).toBe("Autumn term");
  });

  it("drops the key a monthly period is stored under", () => {
    // "2026-12" is how the record is keyed. The dates printed beside it already say December.
    expect(periodName("2026-12")).toBeNull();
  });
});

describe("a period on a list of reports", () => {
  it("says the month in words, because it is what tells two reports apart", () => {
    expect(readablePeriod("2026-11")).toBe("November 2026");
  });

  it("leaves a named period as the academy named it", () => {
    expect(readablePeriod("Autumn term")).toBe("Autumn term");
  });

  it("does not shift the month across a time zone", () => {
    // Built as UTC and read as UTC: a browser in Honolulu must not read 2026-11 as October.
    expect(readablePeriod("2026-01")).toBe("January 2026");
  });
});
