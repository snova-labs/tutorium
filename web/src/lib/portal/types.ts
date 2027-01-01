/** What the portal endpoints answer with. */

export interface PortalEnrollmentSummary {
  id: number;
  batch: string | null;
  course: string | null;
  status: string | null;
  is_current: boolean;
}

export interface PortalLearnerSummary {
  id: number;
  name: string;
  number: string | null;
  enrollments: PortalEnrollmentSummary[];
}

export interface PortalOverview {
  viewer: { name: string; kind: string; email: string | null };
  academy: { name: string };
  terms: Record<string, string>;
  shows_grades: boolean;
  learners: PortalLearnerSummary[];
}

export interface PortalAttendance {
  attended: number;
  counted: number;
  percentage: number | null;
  unmarked: number;
  excused: number;
  made_up: number;
  is_complete: boolean;
  is_informational: boolean;
}

export interface PortalGrades {
  percentage: number | null;
  graded: number;
  missing: number;
  ungraded: number;
  is_complete: boolean;
  explanation: string | null;
}

export interface PortalPeriod {
  label: string;
  starts_local_date: string;
  ends_local_date: string;
}

export interface PortalSession {
  date: string;
  starts_at: string | null;
  status: string;
}

export interface PortalEnrollmentDetail {
  id: number;
  batch: string | null;
  course: string | null;
  status: string | null;
  period: PortalPeriod | null;
  attendance: PortalAttendance | null;
  grades: PortalGrades | null;
  next_sessions: PortalSession[];
}

export interface PortalLearnerDetail {
  learner: { id: number; name: string; number: string | null };
  shows_grades: boolean;
  enrollments: PortalEnrollmentDetail[];
}

export interface PortalReport {
  id: number;
  number: string;
  learner: string | null;
  batch: string | null;
  period: string | null;
  generated_at: string;
}
