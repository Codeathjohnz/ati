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

  /**
   * Opens a print-ready page in a new tab; its "Print / Save as PDF" button
   * uses the browser's print dialog. The tab is opened right away (while the
   * click still counts, so pop-up blockers allow it) and filled in once the
   * report is ready.
   */
  pdf: async (report: ReportKey, filters: ReportFilters) => {
    const tab = window.open('', '_blank')
    tab?.document.write('<p style="font-family:sans-serif;padding:24px;color:#475569">Preparing the report…</p>')
    try {
      const response = await apiClient.get(`/reports/${report}/pdf`, { params: clean(filters), responseType: 'blob' })
      const url = window.URL.createObjectURL(new Blob([response.data], { type: 'text/html' }))
      if (tab) tab.location.href = url
      else window.open(url, '_blank')
    } catch (err) {
      tab?.close()
      throw err
    }
  },
}
