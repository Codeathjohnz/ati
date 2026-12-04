import { apiClient } from './client'

export interface CommentCounts {
  positive: number
  negative: number
  neutral: number
  no_complaint: number
}

export interface RpRankingRow {
  rank: number | null
  key: string
  name: string
  codes: string[]
  responses: number
  trainings_count: number
  latest_training: string | null
  average_rating: number
  rating_score: number
  comment_score: number
  overall_score: number
  net_sentiment: number | null
  comments: CommentCounts
  sources: string[]
}

export interface RpRankingList {
  generated_at: string
  global_average_rating: number
  weights: { rating: number; comments: number }
  min_responses: number
  ranked_count: number
  data: RpRankingRow[]
}

export interface RpComment {
  text: string
  score: number
  field: 'liked_about_rp' | 'disliked_about_rp' | 'other_remarks'
  training: string | null
  date: string | null
}

export interface RpRankingDetail extends Omit<RpRankingRow, 'rank'> {
  name_variants: string[]
  criteria: Record<string, number | null>
  criteria_labels: Record<string, string>
  criteria_average: Record<string, number | null>
  overall_distribution: Record<'1' | '2' | '3' | '4' | '5', number>
  trainings: Array<{ title: string | null; date: string | null; responses: number }>
  sample_comments: { positive: RpComment[]; negative: RpComment[] }
}

export const rpRankingsApi = {
  list: (params: { min_responses?: number; search?: string }) =>
    apiClient.get<RpRankingList>('/admin/rp-rankings', { params }).then((r) => r.data),
  detail: (key: string) => apiClient.get<RpRankingDetail>(`/admin/rp-rankings/${encodeURIComponent(key)}`).then((r) => r.data),
}
