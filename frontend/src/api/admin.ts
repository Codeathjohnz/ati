import { apiClient } from './client'
import type { ActivityLogEntry, DashboardStats } from '../types'

export const adminApi = {
  dashboard: () => apiClient.get<DashboardStats>('/dashboard').then((r) => r.data),
  auditLogs: (params: { page?: number; per_page?: number; action?: string } = {}) =>
    apiClient
      .get<{ data: ActivityLogEntry[]; meta: { current_page: number; last_page: number; total: number } }>(
        '/admin/audit-logs',
        { params },
      )
      .then((r) => r.data),
  storageUsage: () => apiClient.get<StorageUsage>('/admin/storage').then((r) => r.data),
}

export interface StorageConsumer {
  label: string
  path: string
  size_bytes: number
  percent_of_app: number
}

export interface StorageUsage {
  generated_at: string
  filesystem: {
    path: string
    total_bytes: number | null
    used_bytes: number | null
    free_bytes: number | null
    used_percent: number | null
  }
  app_total_bytes: number
  top_consumers: StorageConsumer[]
  other_bytes: number
}
