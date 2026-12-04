import { apiClient } from './client'

export type ReportKey = 'attendance' | 'document-compliance' | 'competency-gaps' | 'demographics'

/** Shared report filters — sent as the query string to preview, PDF and CSV alike. */
export interface ReportFilters {
  date_from?: string
  date_to?: string
  commodity_id?: string
  training_program_id?: string
  chain_level?: string
  province?: string
  city_municipality?: string
  sex?: string
  educational_level?: string
  compliance_status?: string
  competency_level?: string
}

export interface ReportPreview {
  title: string
  filters: string[]
  header: string[]
  rows: Array<Array<string | number | null>>
  total: number
}

const clean = (filters: ReportFilters) => Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== undefined && v !== ''))

const FILE_NAMES: Record<ReportKey, string> = {
  attendance: 'attendance-report',
  'document-compliance': 'document-compliance-report',
  'competency-gaps': 'competency-gap-report',
  demographics: 'trainee-demographics-report',
}

export const reportsApi = {
  preview: (report: ReportKey, filters: ReportFilters) =>
    apiClient.get<ReportPreview>(`/reports/${report}/preview`, { params: clean(filters) }).then((r) => r.data),

  /** CSV download, with today's date in the file name. */
  csv: async (report: ReportKey, filters: ReportFilters) => {
    const response = await apiClient.get(`/reports/${report}`, { params: clean(filters), responseType: 'blob' })
    const url = window.URL.createObjectURL(new Blob([response.data], { type: 'text/csv' }))
    const link = document.createElement('a')
    link.href = url
    link.setAttribute('download', `${FILE_NAMES[report]}-${new Date().toISOString().slice(0, 10)}.csv`)
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.URL.revokeObjectURL(url)
  },

  /** Opens the PDF in a new tab — the browser's viewer gives View, Print and Save. */
  pdf: async (report: ReportKey, filters: ReportFilters) => {
    const response = await apiClient.get(`/reports/${report}/pdf`, { params: clean(filters), responseType: 'blob' })
    const url = window.URL.createObjectURL(new Blob([response.data], { type: 'application/pdf' }))
    window.open(url, '_blank')
  },
}
