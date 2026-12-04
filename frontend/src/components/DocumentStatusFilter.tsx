import clsx from 'clsx'
import type { DocumentStatusEntry, TrainingComplianceEntry } from '../types'

export type DocFilter = 'all' | 'approved' | 'pending' | 'needs_revision' | 'not_submitted'

type Doc = DocumentStatusEntry

/** One status per document, in the words trainees and officers use. */
export function docStatus(doc: Doc): Exclude<DocFilter, 'all'> {
  if (!doc.submitted) return 'not_submitted'
  if (doc.review_status === 'approved') return 'approved'
  if (doc.review_status === 'needs_revision') return 'needs_revision'
  return 'pending'
}

export function matchesFilter(doc: Doc, filter: DocFilter) {
  return filter === 'all' || docStatus(doc) === filter
}

const OPTIONS: Array<{ key: DocFilter; label: string; dot?: string }> = [
  { key: 'all', label: 'All' },
  { key: 'approved', label: 'Approved', dot: 'bg-green-500' },
  { key: 'pending', label: 'Pending review', dot: 'bg-amber-400' },
  { key: 'needs_revision', label: 'Needs revision', dot: 'bg-red-500' },
  { key: 'not_submitted', label: 'Not submitted', dot: 'bg-slate-400' },
]

/** Status pills with live counts across every training's documents. */
export default function DocumentStatusFilter({
  entries,
  value,
  onChange,
}: {
  entries: TrainingComplianceEntry[]
  value: DocFilter
  onChange: (f: DocFilter) => void
}) {
  const all = entries.flatMap((e) => e.documents)
  const count = (key: DocFilter) => all.filter((d) => matchesFilter(d, key)).length

  return (
    <div className="flex flex-wrap gap-2" role="tablist" aria-label="Filter documents by status">
      {OPTIONS.map((o) => (
        <button
          key={o.key}
          role="tab"
          aria-selected={value === o.key}
          onClick={() => onChange(o.key)}
          className={clsx(
            'flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium transition',
            value === o.key ? 'bg-brand-600 text-white' : 'border border-slate-300 bg-white text-slate-600 hover:bg-slate-50',
          )}
        >
          {o.dot && <span aria-hidden className={clsx('h-2 w-2 rounded-full', o.dot)} />}
          {o.label}
          <span className={value === o.key ? 'text-brand-100' : 'text-slate-400'}>{count(o.key)}</span>
        </button>
      ))}
    </div>
  )
}
