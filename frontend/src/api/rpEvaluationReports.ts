import { apiClient } from './client'

/** The two RP evaluation exports, in ATI's own dataset layout (admin only). */
export type RpReportType = 'full' | 'topic'

export interface RpReportFilters {
  date_from?: string
  date_to?: string
  training?: string
  resource_person?: string
}

const FILE_NAMES: Record<RpReportType, string> = {
  full: 'RP_Full_Evaluation_Report',
  topic: 'RP_Topic_Evaluation_Report',
}

const clean = (filters: RpReportFilters) => Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== undefined && v.trim() !== ''))

export const rpEvaluationReportsApi = {
  /** The Excel file, with the same sheet and columns as ATI's own exports. */
  download: async (type: RpReportType, filters: RpReportFilters) => {
    const response = await apiClient.get(`/admin/rp-evaluation-reports/${type}/download`, { params: clean(filters), responseType: 'blob' })
    const url = window.URL.createObjectURL(new Blob([response.data], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }))
    const link = document.createElement('a')
    link.href = url
    link.setAttribute('download', `${FILE_NAMES[type]}_${new Date().getFullYear()}.xlsx`)
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.URL.revokeObjectURL(url)
  },

  /** A print-ready page in a new tab (opened right away so pop-up blockers allow it). */
  print: async (type: RpReportType, filters: RpReportFilters) => {
    const tab = window.open('', '_blank')
    tab?.document.write('<p style="font-family:sans-serif;padding:24px;color:#475569">Preparing the report…</p>')
    try {
      const response = await apiClient.get(`/admin/rp-evaluation-reports/${type}/print`, { params: clean(filters), responseType: 'blob' })
      const url = window.URL.createObjectURL(new Blob([response.data], { type: 'text/html' }))
      if (tab) tab.location.href = url
      else window.open(url, '_blank')
    } catch (err) {
      tab?.close()
      throw err
    }
  },
}
