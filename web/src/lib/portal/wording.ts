import type { PortalAttendance, PortalGrades } from "@/lib/portal/types";

/**
 * What the portal says about a figure, and what it says about how finished that figure is.
 *
 * A parent reads a percentage as a verdict. These say plainly when it is not one yet: a register
 * half-marked and a term half-taught both produce a number that will move, and a portal that
 * shows the number without saying so has misled someone who cannot see the register.
 */

export function attendanceFigure(attendance: PortalAttendance): string {
  return attendance.percentage === null ? "—" : `${attendance.percentage}%`;
}

export function attendanceDetail(attendance: PortalAttendance): string {
  return `${attendance.attended} of ${attendance.counted} ${classWord(attendance.counted)}`;
}

/** The caveats, in the order a parent needs them. Empty when the figure can be read as it stands. */
export function attendanceCaveats(attendance: PortalAttendance): string[] {
  const caveats: string[] = [];

  if (attendance.unmarked > 0) {
    caveats.push(
      `${attendance.unmarked} ${classWord(attendance.unmarked)} not yet marked, so this may still change.`,
    );
  }

  if (attendance.excused > 0) {
    caveats.push(`${attendance.excused} excused, which does not count against this.`);
  }

  if (attendance.made_up > 0) {
    caveats.push(`${attendance.made_up} made up in another class.`);
  }

  if (attendance.is_informational) {
    caveats.push("Attendance here is recorded for information, not required.");
  }

  return caveats;
}

export function gradesFigure(grades: PortalGrades): string {
  return grades.percentage === null ? "—" : `${grades.percentage}%`;
}

/**
 * How much of the work the figure is built on.
 *
 * "Not handed in" is counted as a zero by the academy's own marking, so it is named rather than
 * folded into the total silently.
 */
export function gradesDetail(grades: PortalGrades): string {
  const parts = [`${grades.graded} marked`];

  if (grades.ungraded > 0) {
    parts.push(`${grades.ungraded} still to be marked`);
  }

  if (grades.missing > 0) {
    parts.push(`${grades.missing} not handed in`);
  }

  return parts.join(", ");
}

export function gradesCaveats(grades: PortalGrades): string[] {
  const caveats: string[] = [];

  if (!grades.is_complete) {
    caveats.push("Not everything is marked yet, so this is not the final figure.");
  }

  if (grades.explanation !== null && grades.explanation !== "") {
    caveats.push(grades.explanation);
  }

  return caveats;
}

function classWord(count: number): string {
  return count === 1 ? "class" : "classes";
}

/**
 * A period's name, where it has one worth reading.
 *
 * Monthly periods are labelled "2026-12", which is how the records key them, not how anyone
 * talks. The dates beside it already say which month it is, so the key is noise; a term called
 * "Autumn term" is not, and is kept.
 */
export function periodName(label: string): string | null {
  return /^\d{4}-\d{2}$/.test(label) ? null : label;
}

/**
 * A period's name where a parent needs it to tell two of them apart.
 *
 * Unlike periodName this never drops the month, because on a list of reports the month is the
 * only thing distinguishing one from the next. It says it in words instead of the key.
 */
export function readablePeriod(label: string, locale = "en-GB"): string {
  const monthly = /^(\d{4})-(\d{2})$/.exec(label);

  if (monthly === null) {
    return label;
  }

  const date = new Date(Date.UTC(Number(monthly[1]), Number(monthly[2]) - 1, 1));

  return date.toLocaleDateString(locale, { month: "long", year: "numeric", timeZone: "UTC" });
}
