import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { reportsApi, type ReportFilters, type ReportKey } from '../../api/reports'
import { metaApi } from '../../api/meta'
import { competencyStandardsApi } from '../../api/competencyStandards'
import { trainingProgramsApi } from '../../api/trainingPrograms'
import { extractErrorMessage } from '../../api/client'
import { Button, Card, ErrorBlock, Field, Input, Select } from '../../components/ui'
import RpEvaluationReports from '../../components/RpEvaluationReports'
import { useAuth } from '../../context/AuthContext'

type ReportDef = {
  key: ReportKey
  title: string
  description: string
  icon: string
  tint: string
  /** Shared filters this report ignores (shown so nobody wonders why a filter did nothing). */
  ignores?: Array<keyof ReportFilters>
  extra?: { field: 'compliance_status' | 'competency_level'; label: string; options: string[] }
  /** Which columns the on-screen preview shows (the PDF/CSV have them all). */
  previewCols: number[]
}

const REPORTS: ReportDef[] = [
  {
    key: 'attendance',
    title: 'Training Attendance',
    description: 'Every attendance record — trainee, training, commodity, chain level, date, sessions, hours and absences.',
    icon: '🗓️',
    tint: 'from-sky-500 to-blue-600',
    previewCols: [0, 4, 7],
  },
  {
    key: 'document-compliance',
    title: 'Document Compliance',
    description: 'Per trainee: how many trainings have every required document approved.',
    icon: '📄',
    tint: 'from-amber-500 to-orange-600',
    ignores: ['chain_level'],
    extra: { field: 'compliance_status', label: 'Compliance', options: ['Passed', 'Incomplete', 'Not Tracked', 'No Records'] },
    previewCols: [0, 3, 5],
  },
  {
    key: 'competency-gaps',
    title: 'Competency Gaps',
    description: 'Competency level per commodity, incomplete chain levels and missing required trainings.',
    icon: '🎯',
    tint: 'from-rose-500 to-pink-600',
    extra: { field: 'competency_level', label: 'Competency level', options: ['Foundational', 'Developmental', 'Advanced'] },
    previewCols: [0, 3, 5],
  },
  {
    key: 'demographics',
    title: 'Trainee Demographics',
    description: 'Sex, age, location, LGU income class, education and organization.',
    icon: '👥',
    tint: 'from-emerald-500 to-teal-600',
    ignores: ['chain_level'],
    previewCols: [0, 1, 2, 3],
  },
]

const FILTER_LABELS: Partial<Record<keyof ReportFilters, string>> = {
  date_from: 'From', date_to: 'To', commodity_id: 'Commodity', training_program_id: 'Training', chain_level: 'Chain level',
  province: 'Province', city_municipality: 'City', sex: 'Sex', educational_level: 'Education',
}

function useDebounced<T>(value: T, ms = 400) {
  const [v, setV] = useState(value)
  useEffect(() => {
    const t = window.setTimeout(() => setV(value), ms)
    return () => window.clearTimeout(t)
  }, [value, ms])
  return v
}

export default function Reports() {
  const { user } = useAuth()
  const [filters, setFilters] = useState<ReportFilters>({})
  const debounced = useDebounced(filters)
  const set = (key: keyof ReportFilters, value: string) =>
    setFilters((f) => ({ ...f, [key]: value, ...(key === 'commodity_id' ? { training_program_id: '' } : {}) }))

  const { data: meta } = useQuery({ queryKey: ['meta'], queryFn: metaApi.get })
  const { data: standards } = useQuery({ queryKey: ['competency-standards'], queryFn: competencyStandardsApi.list })
  // Trainings with attendance recorded first (those are the ones reports can show), then the rest.
  const { data: attended } = useQuery({
    queryKey: ['training-programs', 'report-picker', 'attended', filters.commodity_id],
    queryFn: () => trainingProgramsApi.list({ per_page: 100, has_attendees: 1, commodity_id: filters.commodity_id || undefined }),
  })
  const { data: notAttended } = useQuery({
    queryKey: ['training-programs', 'report-picker', 'none', filters.commodity_id],
    queryFn: () => trainingProgramsApi.list({ per_page: 100, has_attendees: 0, commodity_id: filters.commodity_id || undefined }),
  })
  const programs = { data: [...(attended?.data ?? []), ...(notAttended?.data ?? [])] }
  const selectedProgram = programs.data.find((p) => String(p.id) === filters.training_program_id)
  const short = (name: string) => (name.length > 64 ? name.slice(0, 64) + '…' : name)

  const shared = Object.entries(filters).filter(([k, v]) => v && k in FILTER_LABELS) as Array<[keyof ReportFilters, string]>
  const chipText = (key: keyof ReportFilters, value: string) => {
    if (key === 'commodity_id') return standards?.data.find((c) => String(c.id) === value)?.name ?? value
    if (key === 'training_program_id') return programs.data.find((p) => String(p.id) === value)?.name ?? `#${value}`
    return value
  }

  return (
    <div className="space-y-6">
      <div className="rounded-2xl bg-gradient-to-br from-brand-600 to-emerald-700 p-6 text-white shadow-sm">
        <p className="text-xs font-semibold uppercase tracking-widest text-white/80">Data Export &amp; Reports</p>
        <h1 className="mt-1 text-2xl font-semibold">Find exactly the records you need</h1>
        <p className="mt-1 max-w-2xl text-sm text-white/85">
          Set the filters once — every report below updates its preview, and View / Print and Download CSV export exactly those records.
        </p>
      </div>

      {user?.role === 'admin' && <RpEvaluationReports />}

      <Card className="p-5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="text-sm font-semibold text-slate-900">Filters</h2>
          {shared.length > 0 && (
            <button onClick={() => setFilters({})} className="text-xs font-medium text-brand-700 hover:underline">Clear all</button>
          )}
        </div>
        <div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Field label="Attended from"><Input type="date" value={filters.date_from ?? ''} onChange={(e) => set('date_from', e.target.value)} /></Field>
          <Field label="Attended to"><Input type="date" value={filters.date_to ?? ''} onChange={(e) => set('date_to', e.target.value)} /></Field>
          <Field label="Commodity">
            <Select value={filters.commodity_id ?? ''} onChange={(e) => set('commodity_id', e.target.value)}>
              <option value="">All commodities</option>
              {standards?.data.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </Select>
          </Field>
          <Field label="Training program">
            <Select value={filters.training_program_id ?? ''} onChange={(e) => set('training_program_id', e.target.value)}>
              <option value="">All trainings</option>
              {(attended?.data.length ?? 0) > 0 && (
                <optgroup label={`With attendance records (${attended!.meta.total})`}>
                  {attended!.data.map((p) => <option key={p.id} value={p.id}>{short(p.name)} — {p.attendee_count} attended</option>)}
                </optgroup>
              )}
              {(notAttended?.data.length ?? 0) > 0 && (
                <optgroup label={`No attendance recorded yet (${notAttended!.meta.total})`}>
                  {notAttended!.data.map((p) => <option key={p.id} value={p.id}>{short(p.name)} ({p.start_date})</option>)}
                </optgroup>
              )}
            </Select>
          </Field>
          <Field label="Chain level">
            <Select value={filters.chain_level ?? ''} onChange={(e) => set('chain_level', e.target.value)}>
              <option value="">All chain levels</option>
              {(meta?.chain_levels ?? []).map((l) => <option key={l} value={l}>{l}</option>)}
            </Select>
          </Field>
          <Field label="Province">
            <Select value={filters.province ?? ''} onChange={(e) => set('province', e.target.value)}>
              <option value="">All provinces</option>
              {(meta?.provinces ?? []).map((p) => <option key={p} value={p}>{p}</option>)}
            </Select>
          </Field>
          <Field label="City / Municipality"><Input value={filters.city_municipality ?? ''} onChange={(e) => set('city_municipality', e.target.value)} placeholder="e.g. Butuan City" /></Field>
          <div className="grid grid-cols-2 gap-3">
            <Field label="Sex">
              <Select value={filters.sex ?? ''} onChange={(e) => set('sex', e.target.value)}>
                <option value="">All</option>
                <option value="Female">Female</option>
                <option value="Male">Male</option>
              </Select>
            </Field>
            <Field label="Education">
              <Select value={filters.educational_level ?? ''} onChange={(e) => set('educational_level', e.target.value)}>
                <option value="">All</option>
                {(meta?.educational_levels ?? []).map((l) => <option key={l} value={l}>{l}</option>)}
              </Select>
            </Field>
          </div>
        </div>
        {shared.length > 0 && (
          <div className="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-3">
            {shared.map(([k, v]) => (
              <span key={k} className="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-xs text-brand-800">
                <span className="font-semibold">{FILTER_LABELS[k]}:</span> {chipText(k, v)}
                <button onClick={() => set(k, '')} className="ml-0.5 text-brand-600 hover:text-brand-900" aria-label={`Remove ${FILTER_LABELS[k]} filter`}>×</button>
              </span>
            ))}
          </div>
        )}
      </Card>

      <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
        {REPORTS.map((r) => (
          <ReportCard
            key={r.key}
            def={r}
            filters={debounced}
            emptyHint={selectedProgram && (selectedProgram.attendee_count ?? 0) === 0 ? 'No attendance has been recorded for this training yet.' : undefined}
          />
        ))}
      </div>
    </div>
  )
}

function ReportCard({ def, filters, emptyHint }: { def: ReportDef; filters: ReportFilters; emptyHint?: string }) {
  const [extra, setExtra] = useState('')
  const [busy, setBusy] = useState<'pdf' | 'csv' | null>(null)
  const [error, setError] = useState<string | null>(null)
  const params: ReportFilters = { ...filters, ...(def.extra && extra ? { [def.extra.field]: extra } : {}) }

  const { data, isFetching, error: previewError } = useQuery({
    queryKey: ['report-preview', def.key, params],
    queryFn: () => reportsApi.preview(def.key, params),
    placeholderData: (prev) => prev,
  })

  const run = async (kind: 'pdf' | 'csv') => {
    setBusy(kind)
    setError(null)
    try {
      await (kind === 'pdf' ? reportsApi.pdf(def.key, params) : reportsApi.csv(def.key, params))
    } catch (e) {
      setError(extractErrorMessage(e, 'Could not generate the report.'))
    } finally {
      setBusy(null)
    }
  }

  const ignored = (def.ignores ?? []).filter((k) => filters[k])

  return (
    <Card className="flex flex-col overflow-hidden">
      <div className="flex items-start gap-4 border-b border-slate-100 p-5">
        <span className={clsx('flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-2xl text-white shadow-sm', def.tint)} aria-hidden>
          {def.icon}
        </span>
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="font-semibold text-slate-900">{def.title}</h2>
            <span className={clsx('rounded-full px-2.5 py-0.5 text-xs font-semibold', data?.total ? 'bg-brand-50 text-brand-800' : 'bg-slate-100 text-slate-500')}>
              {data ? `${data.total} record${data.total === 1 ? '' : 's'}` : '…'}
            </span>
          </div>
          <p className="mt-0.5 text-sm text-slate-500">{def.description}</p>
          {def.extra && (
            <div className="mt-3 max-w-xs">
              <Select value={extra} onChange={(e) => setExtra(e.target.value)} aria-label={def.extra.label}>
                <option value="">{def.extra.label}: all</option>
                {def.extra.options.map((o) => <option key={o} value={o}>{def.extra!.label}: {o}</option>)}
              </Select>
            </div>
          )}
          {ignored.length > 0 && (
            <p className="mt-2 text-xs text-slate-400">Chain level doesn't apply to this report.</p>
          )}
          <div className="mt-4 flex flex-wrap items-center gap-2">
            <Button size="sm" onClick={() => run('pdf')} disabled={busy !== null || !data?.total}>{busy === 'pdf' ? 'Preparing…' : '🖨 View / Print'}</Button>
            <Button size="sm" variant="secondary" onClick={() => run('csv')} disabled={busy !== null || !data?.total}>{busy === 'csv' ? 'Preparing…' : '⬇ Download CSV'}</Button>
            {error && <p className="text-xs text-red-600">{error}</p>}
          </div>
        </div>
      </div>

      <div className={clsx('flex-1 overflow-x-auto transition-opacity', isFetching && 'opacity-60')}>
        {previewError && <div className="p-4"><ErrorBlock message={extractErrorMessage(previewError)} /></div>}
        {data && data.rows.length > 0 && (
          <table className="min-w-full text-xs">
            <thead className="bg-slate-50 text-left uppercase tracking-wide text-slate-500">
              <tr>{def.previewCols.map((c) => <th key={c} className="whitespace-nowrap px-4 py-2 font-semibold">{data.header[c]}</th>)}</tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.rows.map((row, i) => (
                <tr key={i}>
                  {def.previewCols.map((c, j) => (
                    <td
                      key={c}
                      className={clsx(
                        'truncate px-4 py-2',
                        j === 0 ? 'max-w-[13rem] font-medium text-slate-800' : 'text-slate-600',
                        j > 0 && j < def.previewCols.length - 1 && 'max-w-[13rem]',
                        j === def.previewCols.length - 1 && 'whitespace-nowrap',
                      )}
                      title={String(row[c] ?? '')}
                    >
                      {row[c] ?? '—'}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        )}
        {data && data.rows.length === 0 && (
          <div className="px-5 py-10 text-center">
            <p className="text-sm text-slate-500">{emptyHint ?? 'No records match these filters.'}</p>
            {!emptyHint && <p className="mt-1 text-xs text-slate-400">Try removing a filter — reports only include trainees with recorded attendance.</p>}
          </div>
        )}
        {data && data.total > data.rows.length && (
          <p className="border-t border-slate-100 px-4 py-2 text-xs text-slate-400">
            Showing {data.rows.length} of {data.total} — the full list is in the PDF and CSV ({data.header.length} columns).
          </p>
        )}
      </div>

    </Card>
  )
}
