import { apiClient } from './client'
import type { RpEvaluation, RpEvaluationPayload, RpToEvaluate } from '../types'

export const rpEvaluationsApi = {
  /** The training's Resource Persons (with their topics and whether each is evaluated) and the evaluations so far. */
  mine: (trainingHistoryId: number) =>
    apiClient
      .get<{ data: RpEvaluation | null; resource_persons: RpToEvaluate[]; evaluations: RpEvaluation[] }>(`/trainee/me/training-history/${trainingHistoryId}/evaluation`)
      .then((r) => r.data),
  submit: (trainingHistoryId: number, payload: RpEvaluationPayload) =>
    apiClient
      .post<{ data: RpEvaluation }>(`/trainee/me/training-history/${trainingHistoryId}/evaluation`, payload)
      .then((r) => r.data.data),
}
