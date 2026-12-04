import { apiClient } from './client'
import type { ChainLevel } from '../types'

export interface StandardCourse {
  id: number
  name: string
  chain_level: ChainLevel
  is_required: boolean
  batches: number
}

export interface StandardCommodity {
  id: number
  name: string
  description: string | null
  required_chain_levels: ChainLevel[]
  courses: StandardCourse[]
}

export interface CompetencyStandards {
  chain_levels: ChainLevel[]
  levels: Array<{ name: string; rule: string }>
  data: StandardCommodity[]
}

export interface CoursePayload {
  commodity_id: number
  name: string
  chain_level: ChainLevel
  is_required: boolean
}

export const competencyStandardsApi = {
  /** Public. */
  list: () => apiClient.get<CompetencyStandards>('/competency-standards').then((r) => r.data),
  addCommodity: (payload: { name: string; description?: string }) => apiClient.post('/competency-standards/commodities', payload).then((r) => r.data),
  updateCommodity: (id: number, payload: { name: string; description?: string | null }) =>
    apiClient.put(`/competency-standards/commodities/${id}`, payload).then((r) => r.data),
  removeCommodity: (id: number) => apiClient.delete(`/competency-standards/commodities/${id}`),
  addCourse: (payload: CoursePayload) => apiClient.post('/competency-standards/courses', payload).then((r) => r.data),
  updateCourse: (id: number, payload: CoursePayload) => apiClient.put(`/competency-standards/courses/${id}`, payload).then((r) => r.data),
  removeCourse: (id: number) => apiClient.delete(`/competency-standards/courses/${id}`),
}
