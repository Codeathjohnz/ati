import { Link } from 'react-router-dom'
import clsx from 'clsx'
import type { ChainLevelGap, CommodityCompetency, CompetencyGapSummary, CompetencyLevel, GapStatus } from '../types'
import { Badge, Card, CardHeader } from './ui'

const STATUS_TONE: Record<GapStatus, 'green' | 'amber' | 'red' | 'slate'> = {
  Complete: 'green',
  'Partially Complete (Gap)': 'amber',
  'Incomplete (Gap)': 'red',
  'Not Required': 'slate',
}

const LEVEL_STYLE: Record<CompetencyLevel, string> = {
  Foundational: 'bg-amber-100 text-amber-800',
  Developmental: 'bg-sky-100 text-sky-800',
  Advanced: 'bg-green-100 text-green-800',
}

export function CompetencyLevelBadge({ level }: { level: CompetencyLevel | null }) {
  if (!level) return <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">No standard set</span>
  return <span className={clsx('rounded-full px-2.5 py-0.5 text-xs font-semibold', LEVEL_STYLE[level])}>{level}</span>
}

/**
 * Table 5 shape: Chain Level · Required Training · Completed by Trainee · Gap Status.
 * The overall table passes `commodities`: a level's gap can come from any of
 * them, so instead of a bare Yes/No it shows which commodities need that level
 * and how far along each is.
 */
function ChainTable({ rows, commodities }: { rows: ChainLevelGap[]; commodities?: CommodityCompetency[] }) {
  return (
    // On phones the "Required" column is dropped — a not-required level is
    // already greyed out and its status reads "Not Required".
    <table className="w-full text-sm">
      <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
        <tr>
          <th className="px-3 py-2 sm:px-4">Chain Level</th>
          <th className="hidden px-4 py-2 sm:table-cell">Required</th>
          <th className="px-3 py-2 sm:px-4">
            {commodities ? <>By commodity<span className="hidden sm:inline"> (required courses done)</span></> : 'Completed'}
          </th>
          <th className="px-3 py-2 sm:px-4"><span className="hidden sm:inline">Gap </span>Status</th>
        </tr>
      </thead>
      <tbody className="divide-y divide-slate-100">
        {rows.map((r) => (
          <tr key={r.chain_level} className={clsx(!r.required && 'text-slate-400')}>
            <td className="px-3 py-2 font-medium sm:px-4">{r.chain_level}</td>
            <td className="hidden px-4 py-2 sm:table-cell">{r.required ? 'Yes' : 'No'}</td>
            <td className="px-3 py-2 sm:px-4">
              {commodities ? (
                <LevelByCommodity level={r.chain_level} commodities={commodities} />
              ) : r.required && r.required_courses != null ? (
                `${r.completed_courses} of ${r.required_courses}`
              ) : r.completed ? 'Yes' : 'No'}
            </td>
            <td className="px-3 py-2 sm:px-4"><Badge tone={STATUS_TONE[r.status]}>{r.status}</Badge></td>
          </tr>
        ))}
      </tbody>
    </table>
  )
}

/** e.g. "Coconut 1 of 6 · Rice 1 of 6 · Cacao ✓" — gaps first; each links to its commodity card. */
function LevelByCommodity({ level, commodities }: { level: string; commodities: CommodityCompetency[] }) {
  const needing = commodities
    .map((c) => ({ c, row: c.chain_levels.find((l) => l.chain_level === level) }))
    .filter((x) => x.row?.required)
    .sort((a, b) => Number(a.row!.completed) - Number(b.row!.completed))

  if (needing.length === 0) return <span>—</span>

  return (
    <div className="flex flex-wrap gap-1.5">
      {needing.map(({ c, row }) => (
        <a
          key={c.id}
          href={`#commodity-${c.id}`}
          title={row!.completed ? `${c.name}: all required ${level} courses done` : `${c.name}: ${row!.completed_courses} of ${row!.required_courses} required ${level} courses done — see below`}
          className={clsx(
            'rounded-full px-2 py-0.5 text-xs font-medium hover:underline',
            row!.completed ? 'bg-green-50 text-green-700' : 'bg-amber-50 text-amber-800 ring-1 ring-amber-200',
          )}
        >
          {c.name} {row!.completed ? '✓' : `${row!.completed_courses ?? 0} of ${row!.required_courses ?? 0}`}
        </a>
      ))}
    </div>
  )
}

function CommodityCard({ c, audience }: { c: CommodityCompetency; audience: 'trainee' | 'officer' }) {
  const required = c.courses.filter((x) => x.is_required)
  return (
    <div id={`commodity-${c.id}`} className="scroll-mt-20 rounded-xl border border-slate-200 bg-white">
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
        <div>
          <p className="font-semibold text-slate-900">{c.name}</p>
          <p className="text-xs text-slate-500">
            {c.completed_count} of {c.required_count} required course{c.required_count === 1 ? '' : 's'} completed
            {c.gaps.length > 0 && <> · gaps in {c.gaps.join(', ')}</>}
          </p>
        </div>
        <div className="flex items-center gap-3">
          {c.percent != null && (
            <div className="hidden w-28 sm:block" title={`${c.percent}% of required courses completed`}>
              <div className="h-2 rounded-full bg-slate-100">
                <div className="h-2 rounded-full bg-brand-600" style={{ width: `${c.percent}%` }} />
              </div>
              <p className="mt-0.5 text-right text-[11px] tabular-nums text-slate-500">{c.percent}%</p>
            </div>
          )}
          <CompetencyLevelBadge level={c.competency_level} />
        </div>
      </div>

      <ChainTable rows={c.chain_levels} />

      <div className="border-t border-slate-100 px-4 py-3">
        <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Required trainings</p>
        <ul className="mt-2 space-y-1.5">
          {required.map((course) => (
            <li key={course.id} className="flex flex-wrap items-start justify-between gap-2 text-sm">
              <span className={clsx('flex gap-2', course.attended ? 'text-slate-700' : 'text-slate-900')}>
                <span aria-hidden className={course.attended ? 'text-green-600' : 'text-red-500'}>{course.attended ? '✓' : '✕'}</span>
                <span>
                  {course.name} <span className="text-xs text-slate-400">· {course.chain_level}</span>
                </span>
              </span>
              {!course.attended && (
                course.next_program ? (
                  audience === 'trainee' ? (
                    <Link to={`/trainee/upcoming-training?program=${course.next_program.id}`} className="text-xs font-medium text-brand-700 underline">
                      Next batch {course.next_program.start_date} — join
                    </Link>
                  ) : (
                    <span className="text-xs text-brand-700">Next batch: {course.next_program.start_date}</span>
                  )
                ) : (
                  <span className="text-xs text-slate-400">No batch scheduled yet</span>
                )
              )}
            </li>
          ))}
          {required.length === 0 && <li className="text-sm text-slate-400">No required trainings set for this commodity.</li>}
        </ul>
      </div>
    </div>
  )
}

/**
 * The Competency Gap Analysis result: the overall Table 5 view plus one card
 * per commodity the trainee has trained in.
 */
export default function CompetencyAnalysis({ data, audience }: { data: CompetencyGapSummary; audience: 'trainee' | 'officer' }) {
  const commodities = data.commodities ?? []
  return (
    <div className="space-y-4">
      <Card>
        <CardHeader
          title={audience === 'trainee' ? 'Your Competency Gaps' : 'Competency Gap Analysis'}
          subtitle={
            data.basis === 'standard'
              ? 'Required chain levels come from the competency standard of each commodity you trained in — not every commodity needs all five.'
              : 'No training linked to a commodity standard yet, so all five chain levels are compared (default).'
          }
          action={
            <div className="flex items-center gap-2">
              <Badge tone={data.has_gaps ? 'amber' : 'green'}>{data.gap_count} chain-level gap{data.gap_count === 1 ? '' : 's'}</Badge>
              <Link to="/competency-framework" className="text-xs font-medium text-brand-700 underline">How is this computed?</Link>
            </div>
          }
        />
        <ChainTable rows={data.chain_levels} commodities={commodities.length > 0 ? commodities : undefined} />
        {data.has_gaps && commodities.length > 0 && (
          <p className="border-t border-slate-100 px-4 py-2.5 text-xs text-slate-500">
            A chain level is a gap when <strong>any</strong> of your commodities still needs a required course at that level —
            even if you already completed it for another commodity. Click a commodity to see the trainings left.
          </p>
        )}
      </Card>

      {commodities.length > 0 && (
        <div className="space-y-3">
          <h3 className="text-sm font-semibold text-slate-900">By commodity</h3>
          {/* Commodities with gaps first — that's where the work is. */}
          {[...commodities].sort((a, b) => Number(a.gaps.length === 0) - Number(b.gaps.length === 0)).map((c) => <CommodityCard key={c.id} c={c} audience={audience} />)}
        </div>
      )}
    </div>
  )
}
