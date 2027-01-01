/**
 * A second calendar beside the Gregorian one (SL-511).
 *
 * The server does the converting and the wording. Bikram Sambat needs a published table and the
 * other three need ICU data the browser may or may not carry, but the more important reason is
 * that a parent comparing a report with this screen is comparing two renderings of one sentence:
 * if the phrase were built in both places, the two could drift.
 */

export type SecondCalendarReading = {
  calendar: string;
  label: string;
  starts: string;
  ends: string | null;
  starts_numeric: string;
  ends_numeric: string | null;
  /** The whole phrase, as the server words it: "17 Poush 2083 to 17 Magh 2083 (Bikram Sambat)". */
  span: string;
};

export type PeriodWithSecondCalendar = {
  starts_local_date: string;
  ends_local_date: string;
  second_calendar?: SecondCalendarReading | null;
};

/** The second reading of a period, or null when the academy reads Gregorian only. */
export function secondCalendarSpan(period: PeriodWithSecondCalendar): string | null {
  return period.second_calendar?.span ?? null;
}
