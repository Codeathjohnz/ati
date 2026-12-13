import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useLocation } from 'react-router-dom'
import clsx from 'clsx'
import { monitoringApi } from '../../api/monitoring'
import { extractErrorMessage } from '../../api/client'
import { Card, CardHeader, EmptyState, ErrorBlock, Input, LoadingBlock, Pagination, Select } from '../../components/ui'
import { StatusBadge } from './ProgramMonitoring'

const SHORT: Record<string, string> = {
  attendance_sheet: 'Attendance',
  information_sheet: 'Info Sheet',
  pre_test: 'Pre-test',
  post_test: 'Post-test',
  evaluation_form: 'Evaluation',
  re_entry_plan: 'Re-Entry Plan',
}

const CELL: Record<string, { mark: string; cls: string; label: string }> = {
  approved: { mark: '✓', cls: 'bg-green-100 text-green-800', label: 'Approved' },
  pending: { mark: '…', cls: 'bg-amber-100 text-amber-800', label: 'Submitted, waiting for review' },
  needs_revision: { mark: '↺', cls: 'bg-orange-100 text-orange-800', label: 'Needs revision' },
  rejected: { mark: '✕', cls: 'bg-red-100 text-red-700', label: 'Rejected' },
  missing: { mark: '—', cls: 'bg-slate-100 text-slate-400', label: 'Not submitted' },
}

/**
 * Document Status Tracker: every training a trainee attended, the status of
 * each required post-training document, and the overall compliance computed
 * from them.
 */
export default function ComplianceTracker() {
  const base = useLocation().pathname.startsWith('/admin') ? '/admin' : '/officer'
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [debounced, setDebounced] = useState('')
  const [status, setStatus] = useState('')
  useEffect(() => {
    const t = window.setTimeout(() => setDebounced(search), 350)
    return () => window.clearTimeout(t)
  }, [search])

  const { data, isLoading, error } = useQuery({
    queryKey: ['compliance-tracker', page, debounced, status],
    queryFn: () => monitoringApi.complianceTracker({ page, search: debounced || undefined, status: status || undefined }),
    placeholderData: (prev) => prev,
  })

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-xl font-semibold text-slate-900">Document Compliance Tracker</h1>
        <p className="text-sm text-slate-500">Monitors every trainee's required post-training documents per training, and computes their compliance status automatically.</p>
      </div>

      {data && (
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <Tile label="Attendance records tracked" value={data.summary.records} />
          <Tile label="Passed (complete)" value={data.summary.passed} cls="text-green-700" />
          <Tile label="Incomplete" value={data.summary.incomplete} cls="text-red-600" />
          <Tile label="Compliance rate" value={data.summary.compliance_rate != null ? `${data.summary.compliance_rate}%` : '—'} />
        </div>
      )}

      <Card className="p-5 text-sm text-slate-700">
        <p className="font-semibold text-slate-900">How compliance is computed</p>
        <ol className="mt-2 list-decimal space-y-1 pl-5">
          <li>Each training a trainee attends needs these required documents: {data?.required_documents.map((d) => d.name).join(', ') ?? '…'}.</li>
          <li>Each document is <strong>Yes</strong> only when it is <strong>approved</strong>. Documents the system records itself (QR attendance, online tests, online forms) are approved automatically; uploads are approved by the Project Officer.</li>
          <li>
            <strong>Compliance % = approved documents ÷ required documents × 100.</strong> The status is <StatusBadge status="Passed" /> at 100%, otherwise{' '}
            <StatusBadge status="Incomplete" />.
          </li>
          <li>A trainee's overall status is Passed only when every training they attended is Passed. Imported paper-era records are not tracked.</li>
        </ol>
      </Card>

      <Card>
        <CardHeader title="Per training attended" subtitle="✓ approved · … waiting for review · ↺ needs revision · ✕ rejected · — not submitted" />
        <div className="flex flex-wrap gap-3 border-b border-slate-100 px-5 py-3">
          <Input placeholder="Search trainee or training…" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} className="max-w-xs" />
          <Select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }} className="max-w-[200px]">
            <option value="">All statuses</option>
            <option value="Passed">Passed</option>
            <option value="Incomplete">Incomplete</option>
          </Select>
        </div>
        {isLoading && <LoadingBlock />}
        {error && <div className="p-5"><ErrorBlock message={extractErrorMessage(error)} /></div>}
        {data && data.data.length === 0 && <EmptyState title="No records match" />}
        {data && data.data.length > 0 && (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                  <tr>
                    <th className="px-4 py-2">Trainee / Training</th>
                    {data.required_documents.map((d) => <th key={d.code} className="hidden px-2 py-2 text-center md:table-cell" title={d.name}>{SHORT[d.code] ?? d.name}</th>)}
                    <th className="px-4 py-2">Compliance</th>
                    <th className="px-4 py-2">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {data.data.map((r) => (
                    <tr key={r.training_history_id}>
                      <td className="px-4 py-2.5">
                        <Link to={`/officer/trainees/${r.trainee.id}`} className="font-medium text-slate-800 hover:underline">{r.trainee.name}</Link>
                        <p className="max-w-xs truncate text-xs text-slate-500" title={r.training.name ?? ''}>
                          <Link to={`${base}/training-programs/${r.training.id}`} className="hover:underline">{r.training.name}</Link> · {r.date_attended}
                        </p>
                      </td>
                      {data.required_documents.map((d) => {
                        const c = CELL[r.documents[d.code]?.review_status ?? 'missing'] ?? CELL.missing
                        return (
                          <td key={d.code} className="hidden px-2 py-2.5 text-center md:table-cell">
                            <span title={`${d.name}: ${c.label}`} className={clsx('inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold', c.cls)}>{c.mark}</span>
                          </td>
                        )
                      })}
                      <td className="px-4 py-2.5">
                        <div className="flex items-center gap-2">
                          <div className="h-2 w-16 rounded-full bg-slate-100"><div className={clsx('h-2 rounded-full', r.percent === 100 ? 'bg-green-600' : 'bg-amber-500')} style={{ width: `${r.percent}%` }} /></div>
                          <span className="whitespace-nowrap text-xs tabular-nums text-slate-600">{r.approved}/{r.total} · {r.percent}%</span>
                        </div>
                      </td>
                      <td className="px-4 py-2.5"><StatusBadge status={r.status} /></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination page={data.meta.current_page} lastPage={data.meta.last_page} onChange={setPage} />
          </>
        )}
      </Card>
    </div>
  )
}

function Tile({ label, value, cls }: { label: string; value: React.ReactNode; cls?: string }) {
  return (
    <Card className="px-5 py-4">
      <p className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</p>
      <p className={clsx('mt-1 text-2xl font-semibold tabular-nums', cls ?? 'text-slate-900')}>{value}</p>
    </Card>
  )
}
