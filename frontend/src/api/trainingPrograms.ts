import { apiClient } from './client'
import type { EvaluationCode, PaginatedResponse, TrainingProgram, TrainingTopic } from '../types'

export interface TrainingProgramFilters {
  chain_level?: string
  status?: string
  q?: string
  commodity_id?: number | string
  has_participants?: boolean
  /** true = only trainings with attendance recorded; false = only those without. */
  has_attendees?: boolean | 0 | 1
  page?: number
  per_page?: number
}

export interface TrainingProgramPayload {
  name: string
  tmis_code?: string | null
  description?: string
  resource_person_name?: string
  resource_persons?: string[]
  topics?: TrainingTopic[]
  required_evaluations?: EvaluationCode[]
  digital_documents?: boolean
  chain_levels: string[]
  venue?: string
  max_participants?: number | null
  hours_per_session?: number
  required_hours?: number | null
  start_date: string
  end_date?: string
  status?: string
  is_posted?: boolean
  training_course_id?: number | null
}

export const trainingProgramsApi = {
  /** Names of active Resource Person accounts, for the RP dropdown. */
  rpAccounts: () => apiClient.get<{ data: string[] }>('/resource-person-accounts').then((r) => r.data.data),
  list: (filters: TrainingProgramFilters = {}) =>
    apiClient
      .get<PaginatedResponse<TrainingProgram> & { status_counts?: Record<string, number> }>('/training-programs', {
        params: Object.fromEntries(
          Object.entries(filters)
            .filter(([, v]) => v !== undefined && v !== '' && v !== false)
            .map(([k, v]) => [k, v === true ? 1 : v]),
        ),
      })
      .then((r) => r.data),
  upcoming: () =>
    apiClient.get<{ data: TrainingProgram[] }>('/training-programs-upcoming').then((r) => r.data.data),
  get: (id: number) => apiClient.get<{ data: TrainingProgram }>(`/training-programs/${id}`).then((r) => r.data.data),
  create: (payload: TrainingProgramPayload) =>
    apiClient.post<{ data: TrainingProgram }>('/training-programs', payload).then((r) => r.data.data),
  update: (id: number, payload: Partial<TrainingProgramPayload>) =>
    apiClient.put<{ data: TrainingProgram }>(`/training-programs/${id}`, payload).then((r) => r.data.data),
  remove: (id: number) => apiClient.delete(`/training-programs/${id}`),

  /** Officer/Admin: upload (or replace) the training's poster image. */
  uploadPoster: (id: number, file: File) => {
    const body = new FormData()
    body.append('poster', file)
    return apiClient
      .post<{ poster_url: string }>(`/training-programs/${id}/poster`, body, { headers: { 'Content-Type': 'multipart/form-data' } })
      .then((r) => r.data)
  },
  removePoster: (id: number) => apiClient.delete(`/training-programs/${id}/poster`),
}
