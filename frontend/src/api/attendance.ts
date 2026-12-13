import { apiClient } from './client'
import type { TrainingHistoryRecord } from '../types'

export interface AttendanceQr {
  qr_data_uri: string
  attend_url: string
  expires_at: string
}

/** What a scan recorded: the time in or time out of the morning / afternoon session. */
export interface ScanSession {
  action: 'time_in' | 'time_out' | 'repeat'
  period: 'am' | 'pm'
  session_date: string
  time_in: string
  time_out: string | null
  message: string
}

export const attendanceApi = {
  /** Officer/Admin: generate a scannable attendance QR for a training program. */
  generateQr: (trainingProgramId: number, hours = 24) =>
    apiClient
      .get<AttendanceQr>(`/training-programs/${trainingProgramId}/attendance-qr`, { params: { hours } })
      .then((r) => r.data),

  /** Trainee: redeem a scanned QR code's token, recording their own attendance. */
  scan: (token: string) =>
    apiClient
      .post<{ data: TrainingHistoryRecord; session?: ScanSession }>('/trainee/me/attend', { token })
      .then((r) => ({ ...r.data.data, session: r.data.session })),
}
