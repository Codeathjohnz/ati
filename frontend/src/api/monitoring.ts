import { apiClient } from './client'

export type SessionPeriod = 'am' | 'pm'
export type SessionStatus = 'present' | 'in' | 'no_time_out' | 'absent' | 'upcoming'

export interface SessionRow {
  date: string
  period: SessionPeriod
  time_in: string | null
  time_out: string | null
  hours: number | null
  status: SessionStatus
  /** qr = scanned by the participant; officer = recorded by hand by the Project Officer. */
  source?: 'qr' | 'officer' | null
  log_id?: number | null
}

/** Morning / afternoon attendance of one participant in one training. */
export interface AttendanceSummary {
  tracked: boolean
  note: string | null
  sessions: SessionRow[]
  sessions_scheduled: number
  sessions_attended: number | null
  absences: number | null
  missing_time_out: number
  hours_attended: number | null
  hours_required: number
  complete: boolean
}

export interface TestResult {
  published: boolean
  taken: boolean
  score: number | null
  max_score: number | null
  percentage: number | null
  passed: boolean | null
}

export type ProgressStatus = 'Finished' | 'Incomplete' | 'Not Tracked'

export interface ParticipantProgress {
  training_history_id: number
  registration_id?: number | null
  trainee: { id: number; name: string | null; sex: string | null; city_municipality: string | null }
  date_attended: string | null
  imported: boolean
  attendance: AttendanceSummary
  tests: { pre_test: TestResult; post_test: TestResult }
  test_gain: number | null
  evaluations: Array<{ code: string; short: string; submitted: boolean }>
  documents: { status: string; approved: number; total: number; items: Array<{ code: string; name: string; review_status: string; submitted: boolean }> }
  status: ProgressStatus
  missing: string[]
}

export interface NotYetAttended {
  registration_id: number
  trainee: { id: number; name: string | null; sex: string | null; city_municipality: string | null }
  status: 'selected' | 'waitlisted'
  registered_at: string | null
  added_by_officer: boolean
}

export interface ProgramMonitoring {
  program: {
    id: number
    name: string
    tmis_code: string | null
    start_date: string | null
    end_date: string | null
    venue: string | null
    status: string
    max_participants: number | null
    seats_taken: number
    hours_per_session: number
    required_hours: number
    scheduled_hours: number
    sessions: Array<{ date: string; period: SessionPeriod }>
  }
  summary: {
    participants: number
    finished: number
    incomplete: number
    not_tracked: number
    registered_not_attended: number
    waitlisted: number
    average_hours: number | null
    total_absences: number
    attendance_complete: number
    average_pre_test: number | null
    average_post_test: number | null
    documents_passed: number
  }
  participants: ParticipantProgress[]
  not_yet_attended: NotYetAttended[]
}

export interface ComplianceRow {
  training_history_id: number
  trainee: { id: number; name: string | null }
  training: { id: number; name: string | null }
  date_attended: string | null
  documents: Record<string, { review_status: string; date_submitted: string | null }>
  approved: number
  total: number
  percent: number
  status: string
}

export interface ComplianceTracker {
  required_documents: Array<{ id: number; code: string; name: string }>
  summary: { records: number; passed: number; incomplete: number; compliance_rate: number | null }
  data: ComplianceRow[]
  meta: { current_page: number; last_page: number; total: number }
}

export interface RpPortal {
  name: string
  trainings: Array<{
    id: number
    name: string
    tmis_code: string | null
    start_date: string | null
    end_date: string | null
    venue: string | null
    status: RpTrainingStatus
    days: number
    participants: number
    registered: number
    topics: Array<{ name: string; duration?: string | null }>
    my_evaluations: number
  }>
  rating: null | {
    responses: number
    trainings_count: number
    average_rating: number
    rating_score: number
    comment_score: number
    overall_score: number
    criteria: Record<string, number | null>
    criteria_labels: Record<string, string>
    overall_distribution: Record<string, number>
    rank: { position: number; of: number } | null
    sample_comments: { positive: Array<{ text: string; training: string | null; date: string | null }>; negative: Array<{ text: string; training: string | null; date: string | null }> }
    recent_trainings: Array<{ title: string | null; date: string | null; responses: number }>
  }
}

export type RpTrainingStatus = 'upcoming' | 'ongoing' | 'completed' | 'cancelled'

export interface RpTraining {
  id: number
  name: string
  tmis_code: string | null
  description: string | null
  start_date: string | null
  end_date: string | null
  venue: string | null
  status: RpTrainingStatus
  hours_per_session: number
  sessions: Array<{ date: string; period: SessionPeriod }>
  resource_persons: string[]
  topics: Array<{ name: string; duration: string | null; resource_person: string | null; mine: boolean }>
  participants: Array<{ name: string | null; sex: string | null; city_municipality: string | null; organization: string | null; attended: boolean; status: string }>
}

export const monitoringApi = {
  program: (id: number) => apiClient.get<ProgramMonitoring>(`/training-programs/${id}/monitoring`).then((r) => r.data),
  addParticipant: (id: number, traineeId: number) =>
    apiClient.post<{ message: string }>(`/training-programs/${id}/participants`, { trainee_id: traineeId }).then((r) => r.data),
  setParticipantStatus: (id: number, registrationId: number, status: 'selected' | 'waitlisted') =>
    apiClient.patch<{ message: string }>(`/training-programs/${id}/participants/${registrationId}`, { status }).then((r) => r.data),
  removeParticipant: (id: number, registrationId: number) =>
    apiClient.delete<{ message: string }>(`/training-programs/${id}/participants/${registrationId}`).then((r) => r.data),
  closeSession: (id: number, date: string, period: SessionPeriod) =>
    apiClient.post<{ message: string; count: number }>(`/training-programs/${id}/sessions/close`, { date, period }).then((r) => r.data),
  recordAttendance: (id: number, body: { trainee_id: number; date: string; period: SessionPeriod; time_in: string; time_out: string | null }) =>
    apiClient.put<{ message: string; log_id: number }>(`/training-programs/${id}/attendance`, body).then((r) => r.data),
  removeAttendance: (id: number, logId: number) =>
    apiClient.delete<{ message: string }>(`/training-programs/${id}/attendance/${logId}`).then((r) => r.data),
  complianceTracker: (params: { page?: number; search?: string; status?: string; training_program_id?: number | string }) =>
    apiClient.get<ComplianceTracker>('/compliance-tracker', { params }).then((r) => r.data),
  rpMe: () => apiClient.get<RpPortal>('/resource-person/me').then((r) => r.data),
  rpTraining: (id: number) => apiClient.get<RpTraining>(`/resource-person/trainings/${id}`).then((r) => r.data),
  rpNames: () => apiClient.get<{ data: string[] }>('/admin/resource-person-names').then((r) => r.data.data),
}

export const PERIOD_LABEL: Record<SessionPeriod, string> = { am: 'Morning', pm: 'Afternoon' }

export function formatTime(iso: string | null): string {
  return iso ? new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '—'
}

export function formatDay(date: string): string {
  return new Date(date + 'T00:00:00').toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' })
}
