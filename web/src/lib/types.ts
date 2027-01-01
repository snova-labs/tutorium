/** Shapes of the Laravel API's resources, as the client uses them. */

export interface Me {
  id: number;
  name: string;
  email: string;
  /** This person's own interface language, which wins over the academy's (SL-512). */
  locale: string | null;
  timezone: string | null;
  roles: string[];
  permissions: string[];
  /** `locale` here is the academy's default language, used when a person has set none. */
  tenant: { id: number; name: string; status: string; locale: string | null };
}

export interface Learner {
  id: number;
  number: string;
  name: { legal: string; preferred: string | null; display: string };
  date_of_birth: string | null;
  country: string | null;
  /** Sent on every learner, not only the detail view: the list can be shown with this column. */
  home_timezone: string | null;
  contact: { email: string | null; phone: string | null };
  status: { id: number; name?: string; reason: string | null; changed_on: string | null };
  guardians?: { id: number; name: string; email: string | null; phone: string | null }[];
}

export interface Branch {
  id: number;
  name: string;
  locale_rules: { timezone: string; week_start?: string; weekend_days?: string[] };
  code?: string;
  brand_id?: number;
  is_active?: boolean;
  contact?: { phone: string | null; email: string | null; address: Record<string, string> | null };
  brand?: { id: number; name: string };
}

export interface ReportTemplate {
  id: number;
  name: string;
  blocks: string[];
  closing: string | null;
  locale: string | null;
  is_default: boolean;
  applies_to: { brand_id: number | null; brand: string | null; course_id: number | null; course: string | null };
}

export interface VocabularyTerm {
  id: number;
  name: string;
  /** For imports and integrations. Made from the name once and never changed. */
  code: string;
  /** The one flag that changes behaviour; what it means is on the list, not the term. */
  flag: boolean;
  color: string | null;
  sort: number;
  is_active: boolean;
  /** How many records point at this term. Nothing can be removed once this is above zero. */
  used: number;
}

export interface Vocabulary {
  key: string;
  name: string;
  singular: string;
  about: string;
  flag: { field: string; label: string; off: string; help: string; default: boolean };
  /** Whether a term in use can be switched off instead of removed. */
  deactivates: boolean;
  can_manage: boolean;
  terms: VocabularyTerm[];
}

export interface Closure {
  id: number;
  branch_id: number;
  /** A local date: a branch is closed for its own day, with no time and no zone. */
  date: string;
  name: string;
  blocks_sessions: boolean;
}

export interface Brand {
  id: number;
  name: string;
  code: string;
  is_default: boolean;
  locale: string | null;
  colors: Record<string, string> | null;
  logo_url: string | null;
  sender: { name: string | null; email: string | null };
  branches_count?: number;
}

export interface Batch {
  id: number;
  name: string;
  code: string | null;
  timezone: string;
  timezone_source: "inherited from branch" | "set on this batch";
  runs: { starts_on: string; ends_on: string | null };
  status: string;
  delivery_mode: string;
  accepts_enrollments?: boolean;
  course?: { id: number; name: string };
  branch?: Branch;
}

export interface ClassSession {
  id: number;
  batch_id: number;
  session_type: { id: number; name?: string };
  /** What was agreed, in the batch's clock. Authoritative. */
  local: { date: string; time: string; timezone?: string };
  /** What everything computes on. */
  utc: { starts_at: string; ends_at: string };
  /** A courtesy for someone in another country; null when the viewer has no zone set. */
  viewer: { starts_at: string; timezone: string } | null;
  status: string;
  cancel_reason: string | null;
  meeting_url: string | null;
}

export interface ImportPreview {
  id: number;
  status: "previewed" | "committed" | "discarded" | "failed";
  file: string;
  totals: {
    rows: number;
    ready: number;
    blocked: number;
    possible_duplicates: number;
    created?: number;
    skipped_duplicates?: number;
  } | null;
  blocked: { row: number; reasons: string[]; values: Record<string, string | null> }[];
  possible_duplicates: { row: number; name: string; reason: string; matches: string[] }[];
  ignored_columns: string[];
  sample: Record<string, string | null>[];
  rejects_url: string | null;
  message?: string;
}

export interface Billing {
  plan: { current: string | null; status: string | null; changing_to: string | null; changing_on: string | null };
  payment_method: {
    collection: "card" | "invoice";
    summary: string;
    card: {
      brand: string | null;
      last_four: string;
      exp_month: number;
      exp_year: number;
      expired: boolean;
      expires_soon: boolean;
    } | null;
    card_available: boolean;
    needs_attention: boolean;
  };
  billing_details: { legal_name: string | null; billing_email: string | null; tax_id: string | null; country: string | null };
  trial: { ends_on: string | null; ended: boolean } | null;
  collection: Record<string, unknown> | null;
  available_plans: { code: string; name: string; unit_price: string; minimum: string; current: boolean }[];
}

/** What cancelling does to the academy's data, and on which dates. Read before confirming. */
export interface CancellationTerms {
  already_requested: boolean;
  service_ends_on: string;
  read_only_from: string;
  deleted_on: string;
  retention_days: number;
  /** The period a bill is still coming for, or null when nothing further is owed. */
  final_invoice_period: string | null;
  what_happens: string[];
  taking_your_data: string;
  undo: string;
}

export interface UsageMeter {
  /** Active learners counted today. */
  today: number;
  /** The highest daily count so far this period: what the invoice will say. */
  peak: number;
  peak_on: string | null;
  will_be_billed_for: number;
  basis: string;
  period: { start: string; end: string };
  daily: { date: string; count: number; corrected: boolean }[];
  measured_through: string;
}

export interface Usage {
  meter: UsageMeter;
  /** The counting rules, served with the figure so an invoice is never the first sight of it. */
  what_counts: { counted: string[]; not_counted: string[]; rules: string[] };
  plan: {
    name: string | null;
    status: string | null;
    source: string;
    /** value: a limit (null means unlimited), a boolean for a feature, or a string. */
    entitlements: {
      key: string;
      value: number | boolean | string | null;
      source: "plan" | "override" | "licence" | "default";
      enforcement: "hard" | "soft";
      reason: string | null;
    }[];
  };
  /** Self-hosted installs only; null for a hosted academy, which has a subscription instead. */
  licence: LicenceStatus | null;
}

export interface LicenceStatus {
  /** False once the licence has lapsed: new enrollments are refused, everything else carries on. */
  ok: boolean;
  problem: string | null;
  learners_now: number | null;
  places_left: number | null;
  /** The one sentence worth reading today, or none. */
  warning: string | null;
  licence: {
    id: string;
    licensee: string;
    issued_on: string;
    expires_on: string;
    days_left: number;
    max_learners: number | null;
    notes: string | null;
    grace_ends_on: string;
    in_grace: boolean;
    lapsed: boolean;
  } | null;
}

export interface UsageInvoiceLine {
  description: string;
  period: { start: string; end: string };
  quantity: number;
  /** The day this line's own count came from; a plan change mid-period gives each line its own. */
  basis_date: string | null;
  unit_price: string;
  amount: string;
}

export interface UsageInvoice {
  number: string;
  period: { start: string; end: string };
  quantity: number;
  /** The day the quantity came from, so any figure can be traced back to a day. */
  basis_date: string | null;
  currency: string;
  unit_price: string;
  subtotal: string;
  minimum_adjustment: string;
  tax: string;
  tax_note: string | null;
  total: string;
  status: string;
  /** How the figure was reached, as written when the invoice was raised. */
  notes: string[] | null;
  issued_on: string | null;
  paid_on: string | null;
  lines: UsageInvoiceLine[];
  /** Where the same figures can be had as a PDF (the API's own URL, which needs a token). */
  download: string;
}

export interface AcademySetting {
  key: string;
  value: boolean | number | string | string[] | null;
  type: "switch" | "number" | "choice" | "roles";
  label: string;
  help: string;
  choices: Record<string, string> | null;
  min: number | null;
  max: number | null;
  /** Which level answered: system, tenant, brand, branch, course, batch. */
  source: string;
  /** Whether the stored value was written by the preset or chosen here. */
  origin: "preset" | "academy" | null;
  set_here: boolean;
  /** What the value would be with nothing stored, so a revert can be described. */
  shipped_default: boolean | number | string | string[] | null;
}

export interface SettingGroup {
  key: string;
  name: string;
  settings: AcademySetting[];
}

export interface AttendanceStatus {
  id: number;
  name: string;
  code: string;
  counts_as_attended: boolean;
  counts_in_rate: boolean;
  is_late: boolean;
  color: string | null;
}

export interface RosterRow {
  enrollment_id: number;
  learner_id: number;
  number: string;
  name: string;
  status_id: number | null;
  minutes_late: number | null;
  note: string | null;
  marked: boolean;
}

/** Where each attendance rule came from: the batch, its course, or the academy. */
export type PolicyOrigin = "batch" | "course" | "tenant" | "system";

export interface Register {
  session: {
    id: number;
    batch: { id: number; name: string };
    type: string;
    local: { date: string; time: string; timezone: string };
    status: string;
  };
  policy: {
    is_compulsory: boolean;
    allow_late_join: boolean;
    late_grace_min: number;
    low_threshold_pct: number;
    origins: Record<string, PolicyOrigin>;
  };
  counts_in_rate: boolean;
  statuses: AttendanceStatus[];
  roster: RosterRow[];
}

export type SchemeKind = "points" | "percentage" | "pass_fail" | "letter" | "level" | "rubric";

/** A scheme as the grade book's vocabularies list it, for the form that creates an assessment. */
export interface GradingSchemeOption {
  id: number;
  name: string;
  kind: SchemeKind;
  label: string;
  needs_maximum: boolean;
  config: { bands?: { label: string }[]; ladder?: string[] } | null;
}

export interface AssessmentTypeOption {
  id: number;
  name: string;
  code: string;
  counts_in_submission_rate?: boolean;
}

export interface GradingVocabularies {
  assessment_types: AssessmentTypeOption[];
  grading_schemes: GradingSchemeOption[];
}

export interface GradeCell {
  grade_id: number;
  submission_status_id: number;
  raw_score: string | number | null;
  letter: string | null;
  level_code: string | null;
  passed: boolean | null;
  normalized_pct: string | number | null;
  feedback: string | null;
}

export interface GradeBook {
  assessments: {
    id: number;
    title: string;
    type: string;
    scheme: {
      kind: SchemeKind;
      label: string;
      max_points: string | number | null;
      config: { bands?: { label: string }[]; ladder?: string[] } | null;
    };
    due_local_date: string | null;
    criteria: { id: number; name: string; max_points: string | number }[];
  }[];
  rows: { enrollment_id: number; number: string; name: string; cells: Record<string, GradeCell | null> }[];
  period: { label: string; starts_local_date: string; ends_local_date: string; timezone: string };
  submission_statuses: {
    id: number;
    name: string;
    code: string;
    counts_as_submitted: boolean;
    excluded_from_average: boolean;
    color: string | null;
  }[];
}

export interface Period {
  type: string;
  label: string;
  starts_local_date: string;
  ends_local_date: string;
  timezone: string;
}

export interface ReportReadiness {
  period: Period;
  learners: {
    enrollment_id: number;
    learner: string;
    recipients: number;
    readiness: { is_ready: boolean; gaps: string[] };
    /** No guardian receives reports and the learner has no email: nobody to send it to. */
    blocked: boolean;
  }[];
  ready: number;
  with_gaps: number;
  without_recipients: number;
}

export type ReportRunStatus = "queued" | "running" | "completed" | "completed_with_failures" | "failed";

export interface ReportRun {
  id: number;
  status: ReportRunStatus;
  total: number;
  succeeded: number;
  failed: number;
  progress: number;
  /** Failures, and notes about reports that were generated ("Generated but not sent: …"). */
  failures: { learner: string; reason: string }[];
  finished_at_utc: string | null;
}

export type DeliveryStatus = "queued" | "sent" | "failed" | "bounced";

export interface ReportDelivery {
  id: number;
  to: string;
  name: string | null;
  status: DeliveryStatus;
  error: string | null;
  sent_at_utc: string | null;
}

export interface ArchivedReport {
  id: number;
  number: string;
  learner: string;
  period: string;
  generated_at_utc: string;
  deliveries: ReportDelivery[];
}

export interface NoteCategory {
  id: number;
  name: string;
  report_visible_default: boolean;
}

export interface Enrollment {
  id: number;
  number: string;
  learner_id: number;
  status: { id: number; name?: string };
  ended_on: string | null;
  learner?: Learner;
}

export interface Guardian {
  id: number;
  name: string;
  relation?: string | null;
  contact: { email: string | null; phone: string | null };
  /** Present when read through a learner: how this guardian relates to them. */
  link?: { is_primary: boolean; receives_reports: boolean };
}

export interface LearnerDetail extends Omit<Learner, "guardians"> {
  guardians: Guardian[];
  enrollments: (Enrollment & {
    enrolled_on: string;
    batch?: Batch;
    status: { id: number; name?: string; reason: string | null; counts_toward_billing?: boolean };
  })[];
}

export interface AttendanceRate {
  attended: number;
  counted: number;
  percentage: number | null;
  unmarked: number;
  is_complete: boolean;
  is_informational: boolean;
}

export interface PeriodAverage {
  percentage: number | null;
  graded: number;
  ungraded: number;
  is_complete: boolean;
  explanation: string;
}

export type InvitationStatus = "pending" | "accepted" | "revoked" | "expired";

export interface Invitation {
  id: number;
  email: string;
  role: string;
  status: InvitationStatus;
  invited_by: string | null;
  expires_on: string;
  times_sent: number;
}

export type TermKey = "learner" | "guardian" | "batch" | "course" | "session" | "assessment" | "period";

export type Terms = Record<TermKey, { singular: string; plural: string }>;

export interface EnrollmentStatusOption {
  id: number;
  name: string;
  code: string | null;
  is_terminal: boolean;
  counts_toward_billing: boolean;
  set_by_transfer_only: boolean;
}

export interface Preset {
  code: string;
  name: string;
  vertical: string;
  version: number;
  summary: string;
  sets: Record<string, string>;
}

export interface OnboardingStep {
  key: string;
  title: string;
  hint: string;
  done: boolean;
  detail: string | null;
}

export interface Onboarding {
  dismissed: boolean;
  complete: boolean;
  done: number;
  total: number;
  can_record_attendance: boolean;
  steps: OnboardingStep[];
  sample_data_loaded: boolean;
  preset: string | null;
}

export interface CourseSummary {
  id: number;
  brand_id: number;
  name: string;
  code: string;
  audience: string | null;
  description: string | null;
  periods: { type: string; label: string; anchor_month: number; block_weeks: number; is_computed: boolean };
  is_active: boolean;
  batches_count?: number;
}

export interface TimetableSlot {
  id: number;
  session_type: { id: number; name?: string };
  weekday: { iso: number; name: string };
  start_time_local: string;
  duration_min: number;
  effective_from: string | null;
  effective_to: string | null;
}

export interface StaffMember {
  id: number;
  name: string;
  email: string;
  is_active: boolean;
  roles: string[];
}

export interface SessionTypeOption {
  id: number;
  name: string;
  code: string | null;
  counts_in_attendance: boolean;
}

/** A batch as its own page loads it, with what the setup tools need. */
export interface BatchDetail extends Batch {
  capacity: number | null;
  timetable: TimetableSlot[];
  teachers: { id: number; name: string; email: string }[];
  sessions_count?: number;
}
