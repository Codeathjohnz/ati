import { apiClient } from './client'
import type { EvaluationAnswers, EvaluationCode, EvaluationFormDef, EvaluationFormStatus, EvaluationSummary } from '../types'

export const evaluationFormsApi = {
  /** Definitions of the four forms (titles, fields, rating scales). */
  definitions: () => apiClient.get<{ data: EvaluationFormDef[] }>('/evaluation-forms').then((r) => r.data.data),

  /** Trainee: the forms a training asks for and which are done. */
  mine: (historyId: number) =>
    apiClient.get<{ data: EvaluationFormStatus[] }>(`/trainee/me/training-history/${historyId}/forms`).then((r) => r.data.data),
  answers: (historyId: number, form: EvaluationCode) =>
    apiClient
      .get<{ data: { form: EvaluationCode; answers: EvaluationAnswers; submitted_at: string } | null }>(`/trainee/me/training-history/${historyId}/forms/${form}`)
      .then((r) => r.data.data),
  submit: (historyId: number, form: EvaluationCode, answers: EvaluationAnswers) =>
    apiClient.post(`/trainee/me/training-history/${historyId}/forms/${form}`, { answers }).then((r) => r.data.data),

  /** Officer: who has submitted each required form, with averages and comments. */
  summary: (programId: number) => apiClient.get<EvaluationSummary>(`/training-programs/${programId}/evaluations`).then((r) => r.data),
}
