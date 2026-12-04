import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { rpRankingsApi, type RpComment, type RpRankingRow } from '../../api/rpRankings'
import { extractErrorMessage } from '../../api/client'
import { Card, ErrorBlock, Input, LoadingBlock, Modal, Select } from '../../components/ui'

const MIN_OPTIONS = [5, 10, 20, 50]

const fmtDate = (d: string | null) =>
  d ? new Date(d + (d.length === 10 ? 'T00:00:00' : '')).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }) : '—'

const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`

/**
 * Diverging bar centred on the all-RP average: extends right when this RP is
 * above it, left when below. ±0.5 on a 1–5 scale fills the half-track.
 */
function VsAverage({ value, average, label }: { value: number | null; average: number | null; label: string }) {
  if (value == null || average == null) return <div className="h-2 w-full rounded-full bg-slate-100" />
  const diff = value - average
  const half = Math.min(50, (Math.abs(diff) / 0.5) * 50)
  const text = `${label}: ${value.toFixed(2)} vs all-RP average ${average.toFixed(2)} (${diff >= 0 ? '+' : '−'}${Math.abs(diff).toFixed(2)})`
  return (
    <div className="relative h-2 w-full rounded-full bg-slate-100" title={text} role="img" aria-label={text}>
      <div
        className={clsx('absolute top-0 h-2', diff >= 0 ? 'left-1/2 rounded-r-full bg-green-600' : 'right-1/2 rounded-l-full bg-orange-500')}
        style={{ width: `${half}%` }}
      />
      <div className="absolute -top-0.5 left-1/2 h-3 w-px -translate-x-1/2 bg-slate-400" />
    </div>
  )
}

/** Positive vs negative comments: labelled counts, so it never relies on color alone. */
function CommentSplit({ positive, negative }: { positive: number; negative: number }) {
  const total = positive + negative
  const posPct = total > 0 ? (positive / total) * 100 : 0
  return (
    <div className="min-w-[7rem]">
      <div className="flex h-2 w-full gap-[2px] overflow-hidden rounded-full bg-slate-100" title={`${positive} positive · ${negative} negative comments`}>
        {positive > 0 && <div className="h-2 rounded-l-full bg-green-600" style={{ width: `${posPct}%` }} />}
        {negative > 0 && <div className="h-2 rounded-r-full bg-red-500" style={{ width: `${100 - posPct}%` }} />}
      </div>
      <p className="mt-1 text-[11px] text-slate-500">
        <span className="font-medium text-slate-700">{positive}</span> positive · <span className="font-medium text-slate-700">{negative}</span> negative
      </p>
    </div>
  )
}

function useDebounced<T>(value: T, ms = 300) {
  const [v, setV] = useState(value)
  useEffect(() => {
    const t = window.setTimeout(() => setV(value), ms)
    return () => window.clearTimeout(t)
  }, [value, ms])
  return v
}

export default function RpRankings() {
  const [search, setSearch] = useState('')
  const [minResponses, setMinResponses] = useState(10)
  const [showUnranked, setShowUnranked] = useState(false)
  const [selected, setSelected] = useState<RpRankingRow | null>(null)
  const debounced = useDebounced(search)

  const { data, isLoading, error } = useQuery({
    queryKey: ['admin', 'rp-rankings', minResponses, debounced],
    queryFn: () => rpRankingsApi.list({ min_responses: minResponses, search: debounced || undefined }),
    placeholderData: (prev) => prev,
  })

  const ranked = data?.data.filter((r) => r.rank !== null) ?? []
  const unranked = data?.data.filter((r) => r.rank === null) ?? []
  const podium = !debounced ? ranked.slice(0, 3) : []

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-semibold text-slate-900">Resource Person Rankings</h1>
        <p className="text-sm text-slate-500">
          Ranked from trainees' evaluation ratings and their written comments ({Math.round((data?.weights.rating ?? 0.7) * 100)}% ratings ·{' '}
          {Math.round((data?.weights.comments ?? 0.3) * 100)}% comments).
        </p>
      </div>

      <div className="flex flex-wrap items-end gap-3">
        <div className="w-full max-w-xs">
          <Input placeholder="Search RP name or code…" value={search} onChange={(e) => setSearch(e.target.value)} />
        </div>
        <label className="flex items-center gap-2 whitespace-nowrap text-sm text-slate-600">
          Rank RPs with at least
          <Select value={minResponses} onChange={(e) => setMinResponses(Number(e.target.value))} className="w-24">
            {MIN_OPTIONS.map((n) => <option key={n} value={n}>{n}</option>)}
          </Select>
          responses
        </label>
      </div>

      {isLoading && <LoadingBlock label="Analysing evaluations…" />}
      {error && <ErrorBlock message={extractErrorMessage(error)} />}

      {podium.length > 0 && (
        <div className="grid gap-4 md:grid-cols-3">
          {podium.map((rp) => (
            <button
              key={rp.key}
              onClick={() => setSelected(rp)}
              className="rounded-2xl border border-slate-200 bg-white p-5 text-left shadow-sm transition hover:border-brand-300 hover:shadow"
            >
              <div className="flex items-center justify-between">
                <span className="text-xs font-semibold uppercase tracking-widest text-brand-700">#{rp.rank}</span>
                <span className="text-2xl font-semibold tabular-nums text-slate-900">{rp.overall_score.toFixed(1)}</span>
              </div>
              <p className="mt-2 line-clamp-2 font-semibold leading-snug text-slate-900">{rp.name}</p>
              <p className="mt-1 text-xs text-slate-500">
                ★ {rp.average_rating.toFixed(2)} average · {plural(rp.responses, 'response')} · {plural(rp.trainings_count, 'training')}
              </p>
              <p className="mt-3 text-xs text-slate-500">
                <span className="font-medium text-slate-700">{rp.comments.positive}</span> positive ·{' '}
                <span className="font-medium text-slate-700">{rp.comments.negative}</span> negative comments
              </p>
            </button>
          ))}
        </div>
      )}

      {data && (
        <Card>
          <div className="overflow-x-auto">
            <table className="min-w-full text-sm">
              <thead className="border-b border-slate-200 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                  <th className="px-4 py-3 w-14">Rank</th>
                  <th className="px-4 py-3">Resource Person</th>
                  <th className="px-4 py-3 text-right">Score</th>
                  <th className="px-4 py-3">Rating</th>
                  <th className="px-4 py-3">Comments</th>
                  <th className="px-4 py-3 text-right">Responses</th>
                  <th className="px-4 py-3 text-right">Trainings</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {ranked.map((rp) => <Row key={rp.key} rp={rp} onOpen={() => setSelected(rp)} />)}
                {ranked.length === 0 && (
                  <tr><td colSpan={7} className="px-4 py-10 text-center text-slate-400">No Resource Person matches.</td></tr>
                )}
              </tbody>
            </table>
          </div>

          {unranked.length > 0 && (
            <div className="border-t border-slate-100">
              <button
                onClick={() => setShowUnranked((s) => !s)}
                className="w-full px-4 py-3 text-left text-sm font-medium text-slate-600 hover:bg-slate-50"
              >
                {showUnranked ? '▾' : '▸'} {unranked.length} RP{unranked.length === 1 ? '' : 's'} with fewer than {minResponses} responses — not ranked yet
              </button>
              {showUnranked && (
                <table className="min-w-full text-sm">
                  <tbody className="divide-y divide-slate-100">
                    {unranked.map((rp) => <Row key={rp.key} rp={rp} onOpen={() => setSelected(rp)} />)}
                  </tbody>
                </table>
              )}
            </div>
          )}

          <p className="border-t border-slate-100 px-4 py-3 text-xs text-slate-400">
            Scores are adjusted for the number of responses, so a few perfect ratings can't outrank many near-perfect ones. All-RP average rating:{' '}
            {data.global_average_rating.toFixed(2)} / 5. Updated {new Date(data.generated_at).toLocaleString()}.
          </p>
        </Card>
      )}

      <Modal open={selected !== null} onClose={() => setSelected(null)} title={selected ? selected.name : 'Resource Person'} wide>
        {selected && <RpDetail rpKey={selected.key} rank={selected.rank} />}
      </Modal>
    </div>
  )
}

function Row({ rp, onOpen }: { rp: RpRankingRow; onOpen: () => void }) {
  return (
    <tr onClick={onOpen} className="cursor-pointer hover:bg-slate-50">
      <td className="px-4 py-3 font-semibold tabular-nums text-slate-700">{rp.rank ?? '—'}</td>
      <td className="px-4 py-3">
        <p className="font-medium text-slate-900">{rp.name}</p>
        <p className="text-xs text-slate-400">{rp.codes.slice(0, 2).join(', ')}{rp.codes.length > 2 ? ` +${rp.codes.length - 2}` : ''}</p>
      </td>
      <td className="px-4 py-3 text-right font-semibold tabular-nums text-slate-900" title={`Ratings ${rp.rating_score.toFixed(1)} · comments ${rp.comment_score.toFixed(1)}`}>
        {rp.overall_score.toFixed(1)}
      </td>
      <td className="px-4 py-3 tabular-nums text-slate-700" title={`Average of the 10 criteria across ${rp.responses} responses`}>
        ★ {rp.average_rating.toFixed(2)}
      </td>
      <td className="px-4 py-3"><CommentSplit positive={rp.comments.positive} negative={rp.comments.negative} /></td>
      <td className="px-4 py-3 text-right tabular-nums text-slate-700">{rp.responses}</td>
      <td className="px-4 py-3 text-right tabular-nums text-slate-700">{rp.trainings_count}</td>
    </tr>
  )
}

function RpDetail({ rpKey, rank }: { rpKey: string; rank: number | null }) {
  const { data, isLoading, error } = useQuery({ queryKey: ['admin', 'rp-rankings', 'detail', rpKey], queryFn: () => rpRankingsApi.detail(rpKey) })

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error)} />

  const dist = data.overall_distribution
  const distMax = Math.max(1, ...Object.values(dist))
  const c = data.comments

  return (
    <div className="space-y-6">
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <Stat label="Rank" value={rank ? `#${rank}` : 'Not ranked'} />
        <Stat label="Overall score" value={data.overall_score.toFixed(1)} hint="out of 100" />
        <Stat label="Rating" value={`★ ${data.average_rating.toFixed(2)}`} hint={plural(data.responses, 'response')} />
        <Stat label="Comment score" value={data.comment_score.toFixed(1)} hint={`${c.positive} positive · ${c.negative} negative`} />
      </div>

      <section>
        <div className="flex flex-wrap items-baseline justify-between gap-2">
          <h3 className="text-sm font-semibold text-slate-900">Rating per criterion</h3>
          <p className="text-xs text-slate-500">
            Compared with the average of all RPs (centre line): <span className="font-medium text-green-700">▲ above</span> ·{' '}
            <span className="font-medium text-orange-700">▼ below</span>
          </p>
        </div>
        <div className="mt-3 grid gap-y-2">
          {Object.entries(data.criteria_labels).map(([field, label]) => {
            const v = data.criteria[field]
            const avg = data.criteria_average[field]
            const diff = v != null && avg != null ? v - avg : null
            return (
              <div key={field} className="flex items-center gap-3 text-sm">
                <span className="w-44 shrink-0 whitespace-nowrap text-slate-600">{label}</span>
                <VsAverage value={v} average={avg} label={label} />
                <span className="w-9 shrink-0 text-right tabular-nums text-slate-800">{v?.toFixed(2) ?? '—'}</span>
                <span className="w-14 shrink-0 whitespace-nowrap text-right text-xs tabular-nums text-slate-500">
                  {diff == null ? '' : `${diff >= 0 ? '▲' : '▼'} ${Math.abs(diff).toFixed(2)}`}
                </span>
              </div>
            )
          })}
        </div>
      </section>

      <section>
        <h3 className="text-sm font-semibold text-slate-900">Overall satisfaction given</h3>
        <div className="mt-3 flex h-28 items-end gap-2">
          {(['1', '2', '3', '4', '5'] as const).map((k) => (
            <div key={k} className="flex flex-1 flex-col items-center justify-end gap-1" title={`${dist[k]} responses rated ${k}`}>
              <span className="text-[11px] tabular-nums text-slate-500">{dist[k]}</span>
              <div className="w-full max-w-12 rounded-t bg-brand-600" style={{ height: `${Math.max(2, (dist[k] / distMax) * 80)}px` }} />
              <span className="text-xs text-slate-600">{k}★</span>
            </div>
          ))}
        </div>
      </section>

      <section className="grid gap-5 md:grid-cols-2">
        <CommentList title="What trainees praised" tone="positive" items={data.sample_comments.positive} />
        <CommentList title="What trainees criticised" tone="negative" items={data.sample_comments.negative} />
      </section>
      <p className="-mt-3 text-xs text-slate-400">
        {c.no_complaint} trainee{c.no_complaint === 1 ? '' : 's'} answered "nothing" to what they disliked; {c.neutral} comment{c.neutral === 1 ? ' was' : 's were'} neutral.
      </p>

      <section>
        <h3 className="text-sm font-semibold text-slate-900">Trainings handled ({data.trainings.length})</h3>
        <div className="mt-2 max-h-56 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200">
          {data.trainings.map((t, i) => (
            <div key={i} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
              <span className="min-w-0 truncate text-slate-700" title={t.title ?? ''}>{t.title ?? 'Untitled training'}</span>
              <span className="shrink-0 text-xs text-slate-400">{fmtDate(t.date)} · {plural(t.responses, 'response')}</span>
            </div>
          ))}
        </div>
      </section>

      {(data.name_variants.length > 1 || data.codes.length > 1) && (
        <p className="text-xs text-slate-400">
          Combined records — spelled as: {data.name_variants.join(' / ')}. Codes: {data.codes.join(', ')}.
        </p>
      )}
    </div>
  )
}

function Stat({ label, value, hint }: { label: string; value: string; hint?: string }) {
  return (
    <div className="rounded-xl border border-slate-200 p-3">
      <p className="text-[11px] font-medium uppercase tracking-wide text-slate-500">{label}</p>
      <p className="mt-1 text-lg font-semibold tabular-nums text-slate-900">{value}</p>
      {hint && <p className="text-[11px] text-slate-400">{hint}</p>}
    </div>
  )
}

const FIELD_LABEL: Record<RpComment['field'], string> = {
  liked_about_rp: 'Liked',
  disliked_about_rp: 'Disliked',
  other_remarks: 'Remarks',
}

function CommentList({ title, tone, items }: { title: string; tone: 'positive' | 'negative'; items: RpComment[] }) {
  return (
    <div>
      <h3 className="flex items-center gap-2 text-sm font-semibold text-slate-900">
        <span className={clsx('inline-flex h-5 w-5 items-center justify-center rounded-full text-xs text-white', tone === 'positive' ? 'bg-green-600' : 'bg-red-500')} aria-hidden>
          {tone === 'positive' ? '+' : '−'}
        </span>
        {title}
      </h3>
      <ul className="mt-2 max-h-72 space-y-2 overflow-y-auto">
        {items.map((cm, i) => (
          <li key={i} className="rounded-lg bg-slate-50 px-3 py-2 text-sm">
            <p className="text-slate-800">“{cm.text}”</p>
            <p className="mt-1 text-[11px] text-slate-400">
              {FIELD_LABEL[cm.field]} · {cm.training ?? 'Training'}{cm.date ? ` · ${fmtDate(cm.date)}` : ''}
            </p>
          </li>
        ))}
        {items.length === 0 && <li className="text-sm text-slate-400">None.</li>}
      </ul>
    </div>
  )
}
