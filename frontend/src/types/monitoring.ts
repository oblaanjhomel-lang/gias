// Mirrors backend WeeklyReportResource, DeploymentDetailResource, MonitoringRowResource,
// DeploymentProgressResource and DeploymentMonitoringService::summary().

/** active → completed → closed (automatic); withdrawn = cancelled placement. */
export type DeploymentStatus = 'active' | 'completed' | 'closed' | 'withdrawn'

export type ReportStatus = 'draft' | 'submitted' | 'signed' | 'returned'

export type Day = 'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun'

export const DAYS: Day[] = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']

export const DAY_LABELS: Record<Day, string> = {
  mon: 'Mon',
  tue: 'Tue',
  wed: 'Wed',
  thu: 'Thu',
  fri: 'Fri',
  sat: 'Sat',
  sun: 'Sun',
}

export type DailyHours = Record<Day, number>

export const MAX_WEEK_HOURS = 60

export interface WeeklyReport {
  id: number
  deployment_id: number
  week_number: number
  /** Y-m-d, computed by the server. */
  period_start: string
  period_end: string
  daily_hours: DailyHours
  total_hours: number
  tasks: string
  learnings: string | null
  status: ReportStatus
  submitted_at: string | null
  signed_at: string | null
  signed_by?: string | null
  return_note: string | null
  /** Partner lists only. */
  intern?: { name: string; program: string | null } | null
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

export interface ReportPayload {
  daily_hours: DailyHours
  tasks: string
  learnings: string | null
}
