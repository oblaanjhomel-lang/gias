// Mirrors backend WeeklyReportResource, DeploymentDetailResource, MonitoringRowResource,
// DeploymentProgressResource and DeploymentMonitoringService::summary().

import type { CheckInFlag, CheckInSlotName } from '@/types/checkIn'

/** active → completed → closed (automatic); withdrawn = cancelled placement. */
export type DeploymentStatus = 'active' | 'completed' | 'closed' | 'withdrawn'

export type ReportStatus = 'draft' | 'submitted' | 'signed' | 'returned'

/** Revision R5: one Daily Time Record day (DtrEntryResource). Times are HH:MM (24-hour). */
export interface DtrEntry {
  /** Y-m-d */
  date: string
  /** "Mon" … "Sun" */
  weekday: string
  am_in: string | null
  am_out: string | null
  pm_in: string | null
  pm_out: string | null
  minutes: number
  hours: number
  remarks: string | null
  /** Logged more than 3 days after the day (informational). */
  late_entry: boolean
  week_number?: number
  /**
   * Optional daily verification by the on-site supervisor: verified (the day, or its week was
   * countersigned), flagged for the student to fix, or pending.
   */
  verification?: DtrVerification
  /** When the supervisor verified this day (null if not, or only through the countersignature). */
  verified_at: string | null
  /** What the supervisor asked the student to fix (flagged days only). */
  flag_note: string | null
  /** Every time of the day came from a verified photo check-in (DTR lists only). */
  photo_verified?: boolean
  /** The photo check-in behind each logged time; null = typed by hand (DTR lists only). */
  check_ins?: Record<CheckInSlotName, DtrSlotCheckIn | null>
  /** The signed-in student can still change it. Always false for other roles. */
  editable: boolean
}

export type DtrVerification = 'verified' | 'flagged' | 'pending'

export interface DtrSlotCheckIn {
  id: number
  verified: boolean
  flags: CheckInFlag[]
  /** Metres from the partner's pin, when the phone sent its location. */
  distance_m: number | null
}

/** GET /api/partner/dtr: a day still open for verification, with its intern. */
export interface PartnerDtrDay extends DtrEntry {
  deployment_id: number
  intern: { name: string; student_number: string }
}

export interface PartnerDtrCounts {
  pending: number
  flagged: number
  verified: number
  /** Days left out of the list: every time from a verified photo check-in. */
  photo_verified: number
}

/** PUT /api/student/dtr/{date}. Fill a whole pair (in + out) or leave both null. */
export interface DtrEntryPayload {
  am_in: string | null
  am_out: string | null
  pm_in: string | null
  pm_out: string | null
  remarks: string | null
}

interface DtrDeploymentMeta {
  deployment_id: number
  deployment_status: DeploymentStatus
  start_date: string
  end_date: string | null
  /** Today on the local (Philippine) calendar, Y-m-d. */
  today: string
}

/** GET /api/student/dtr?week=N */
export interface DtrWeekMeta extends DtrDeploymentMeta {
  week: { week_number: number; period_start: string; period_end: string }
  report: {
    id: number
    status: ReportStatus
    total_hours: number
    return_note: string | null
  } | null
  /** The student can still log days in this week. */
  editable: boolean
}

/** GET …/dtr?month=YYYY-MM */
export interface DtrMonthMeta extends DtrDeploymentMeta {
  month: string
  days_logged: number
  total_hours: number
  late_entries: number
}

export interface WeeklyReport {
  id: number
  deployment_id: number
  week_number: number
  /** Y-m-d, computed by the server. */
  period_start: string
  period_end: string
  /** Revision R5: the sum of the week's DTR entries, computed by the server. */
  total_hours: number
  /** Null on a draft the server created for a DTR entry, until the student writes them. */
  tasks: string | null
  learnings: string | null
  status: ReportStatus
  submitted_at: string | null
  signed_at: string | null
  signed_by?: string | null
  return_note: string | null
  /** Partner lists only. */
  intern?: { name: string; program: string | null } | null
  /** Partner report view only: the week's DTR. */
  dtr_entries?: DtrEntry[]
}

export type MonitoringStatus = 'active' | 'overdue' | 'completed' | 'closed' | 'withdrawn'

export interface Progress {
  signed_hours: number
  pending_hours: number
  required_hours: number
  missing_hours: number
  percent: number
  weeks_elapsed: number
  last_report_period_end: string | null
  is_overdue: boolean
  status: MonitoringStatus
}

/** A week that has started on the student's active deployment. */
export interface ReportWeek {
  week_number: number
  period_start: string
  period_end: string
  report_id: number | null
  status: ReportStatus | null
}

export interface DeploymentDetail {
  id: number
  status: DeploymentStatus
  start_date: string
  end_date: string | null
  completed_at: string | null
  completed_by: string | null
  completion_note: string | null
  closed_at: string | null
  /** Set while the deployment is reopened for corrections (latest event is a reopen). */
  reopened: ReopenBanner | null
  /** Coordinator / admin only: every close and reopen, latest first. */
  status_events: DeploymentStatusEvent[] | null
  student: {
    id: number
    name: string
    student_number: string
    program: { code: string; name: string } | null
  }
  partner: {
    id: number
    company_name: string
    address: string
    city: string
    province: string
    contact_person: string
    contact_number: string | null
  }
  coordinator: { name: string; email: string } | null
  progress: Progress
  reports: WeeklyReport[]
  /** Student view only. */
  weeks: ReportWeek[] | null
}

export type StatusEventTrigger =
  | 'report_signed'
  | 'report_returned'
  | 'evaluation_reviewed'
  | 'deployment_completed'
  | 'manual_close'
  | 'reopen'

/** One close or reopen (Revisions R2/R3). */
export interface DeploymentStatusEvent {
  id: number
  type: 'closed' | 'reopened'
  trigger: StatusEventTrigger
  /** Required for reopened events. */
  reason: string | null
  /** Name of the person whose action caused it. */
  actor: string | null
  at: string
  snapshot: {
    signed_hours: number
    required_hours: number
    pending_reports: number
    final_evaluation_status: string | null
  }
}

export interface ReopenBanner {
  reason: string | null
  by: string | null
  at: string
}

/** GET /api/monitoring/deployments/{id}/close-check */
export interface CloseCheck {
  conditions: {
    key: 'completed' | 'hours' | 'no_pending_reports' | 'final_reviewed'
    met: boolean
    detail: string
  }[]
  can_close_now: boolean
}

/** GET …/close-impact: would the pending action close the deployment? */
export interface CloseImpact {
  would_close: boolean
  /** Weekly reports only. */
  would_close_on_return?: boolean
  intern_name?: string
}

export interface MonitoringRow {
  id: number
  student: { id: number; name: string; student_number: string; program: string | null }
  partner: { id: number; company_name: string; city: string }
  start_date: string
  status: DeploymentStatus
  progress: Progress
}

export interface MonitoringSummary {
  active: number
  overdue: number
  completed: number
  closed: number
  withdrawn: number
  reports_awaiting_signature: number
  average_percent: number | null
}

export type MonitoringFilter = 'all' | 'active' | 'overdue' | 'completed' | 'closed' | 'withdrawn'

export interface PartnerIntern {
  id: number
  intern: { name: string; program: string | null }
  start_date: string
  status: DeploymentStatus
  progress: Progress
  /** Reopened for corrections (who, why) while it is open again. */
  reopened: ReopenBanner | null
}

/** Revision R5: tasks and learnings only; the hours come from the week's DTR. */
export interface ReportPayload {
  tasks: string
  learnings: string | null
}
