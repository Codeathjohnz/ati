import { useState } from 'react'
import { rpEvaluationReportsApi, type RpReportFilters, type RpReportType } from '../api/rpEvaluationReports'
import { extractErrorMessage } from '../api/client'
import { Button, Card, ErrorBlock, Field, Input } from './ui'

const REPORTS: Array<{ type: RpReportType; title: string; description: string; icon: string }> = [
  {
    type: 'full',
    title: 'RP Full Evaluation Report',
    description: 'One row per respondent per Resource Person — all ten ratings plus what they liked, disliked and other remarks.',
    icon: '🧑‍🏫',
  },
  {
    type: 'topic',
    title: 'RP Topic Evaluation Report',
    description: 'One row per respondent per topic — relevance, time allotment, methodology and suggested topics.',
    icon: '📚',
  },
]

/**
 * Admin only: the Resource Person evaluation reports in the same layout as
 * ATI's own Excel exports (sheet name and columns), covering the imported
 * records and the evaluations trainees submitted in the portal.
 */
export default function RpEvaluationReports() {
  const [filters, setFilters] = useState<RpReportFilters>({})
  const [busy, setBusy] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const set = (key: keyof RpReportFilters, value: string) => setFilters((f) => ({ ...f, [key]: value }))

  const run = async (type: RpReportType, kind: 'excel' | 'print') => {
    setBusy(`${type}-${kind}`)
    setError(null)
    try {
      await (kind === 'excel' ? rpEvaluationReportsApi.download(type, filters) : rpEvaluationReportsApi.print(type, filters))
    } catch (e) {
      setError(extractErrorMessage(e, 'Could not generate the report.'))
    } finally {
      setBusy(null)
    }
  }

  return (
    <Card className="overflow-hidden">
      <div className="border-b border-slate-100 bg-gradient-to-r from-violet-50 to-white p-5">
        <p className="text-xs font-semibold uppercase tracking-widest text-violet-700">Admin · ATI dataset format</p>
        <h2 className="mt-1 text-lg font-semibold text-slate-900">Resource Person Evaluation Reports</h2>
        <p className="mt-1 text-sm text-slate-600">
          The same sheets and columns as ATI's own RP evaluation exports — imported records plus every evaluation submitted in the portal.
          Leave the filters empty for everything.
        </p>
      </div>
      <div className="space-y-5 p-5">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Field label="Delivered from"><Input type="date" value={filters.date_from ?? ''} onChange={(e) => set('date_from', e.target.value)} /></Field>
          <Field label="Delivered to"><Input type="date" value={filters.date_to ?? ''} onChange={(e) => set('date_to', e.target.value)} /></Field>
          <Field label="Training (title or TMIS code)"><Input value={filters.training ?? ''} onChange={(e) => set('training', e.target.value)} placeholder="e.g. Goat Production" /></Field>
          <Field label="Resource Person"><Input value={filters.resource_person ?? ''} onChange={(e) => set('resource_person', e.target.value)} placeholder="Name" /></Field>
        </div>

        {error && <ErrorBlock message={error} />}

        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {REPORTS.map((r) => (
            <div key={r.type} className="flex flex-col gap-3 rounded-xl border border-slate-200 p-4">
              <div className="flex items-start gap-3">
                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-xl" aria-hidden>{r.icon}</span>
                <div>
                  <h3 className="text-sm font-semibold text-slate-900">{r.title}</h3>
                  <p className="mt-0.5 text-xs text-slate-500">{r.description}</p>
                </div>
              </div>
              <div className="mt-auto flex flex-wrap gap-2">
                <Button onClick={() => run(r.type, 'excel')} disabled={busy !== null}>
                  {busy === `${r.type}-excel` ? 'Preparing…' : 'Download Excel'}
                </Button>
                <Button variant="secondary" onClick={() => run(r.type, 'print')} disabled={busy !== null}>
                  {busy === `${r.type}-print` ? 'Preparing…' : 'View / Print'}
                </Button>
              </div>
            </div>
          ))}
        </div>
        <p className="text-xs text-slate-400">The full, unfiltered set is large (about 20,000+ rows) — the Excel file can take a few seconds. View / Print shows up to 2,000 rows.</p>
      </div>
    </Card>
  )
}
