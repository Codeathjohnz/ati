import { apiClient } from './client'

export interface AppNotification {
  id: string
  data: {
    kind: 'new' | 'changed'
    training_program_id: number
    title: string
    name: string
    start_date: string | null
    end_date: string | null
    venue: string | null
    status: string
    organizer: string | null
  }
  read_at: string | null
  created_at: string
}

export const notificationsApi = {
  list: () => apiClient.get<{ unread_count: number; data: AppNotification[] }>('/notifications').then((r) => r.data),
  markRead: (id: string) => apiClient.post(`/notifications/${id}/read`),
  markAllRead: () => apiClient.post('/notifications/read-all'),
}
