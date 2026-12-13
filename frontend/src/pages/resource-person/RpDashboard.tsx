import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { monitoringApi } from '../../api/monitoring'
import { extractErrorMessage } from '../../api/client'
import { Badge, Card, CardHeader, EmptyState, ErrorBlock, LoadingBlock, StatTile } from '../../components/ui'

/** Resource Person home: the trainings they handle and how participants rated them. */
export default function RpDashboard() {
  const { data, isLoading, error } = useQuery({ queryKey: ['resource-person', 'me'], queryFn: monitoringApi.rpMe })

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error, 'Could not load your trainings.')} />
  const r = data.rating

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-semibold text-slate-900">Welcome, {data.name}</h1>
        <p className="text-sm text-slate-500">The trainings you handle as a Resource Person, and how participants rated you.</p>
      </div>

      {r ? (
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
          <StatTile label="Average rating" value={`${r.average_rating.toFixed(2)} / 5`} hint={`${r.responses} evaluations`} />
          <StatTile label="Overall score" value={`${r.overall_score}`} hint="Ratings 70% + comments 30%" />
          <StatTile label="Rank" value={r.rank ? `#${r.rank.position}` : '—'} hint={r.rank ? `of ${r.rank.of} Resource Persons` : 'Needs at least 10 evaluations'} />
          <StatTile label="Trainings evaluated" value={r.trainings_count} />
        </div>
      ) : (
        <Card className="p-5 text-sm text-slate-600">No evaluations have been recorded for you yet. Your ratings appear here once participants evaluate you.</Card>
      )}

      <Card>
        <CardHeader title="My trainings" subtitle="Trainings that list you as a Resource Person. Open one to see its participants." />
        {data.trainings.length === 0 ? (
          <EmptyState title="No trainings list you yet" description="Ask the Project Officer to add your name exactly as on this account to the training's Resource Persons." />
        ) : (
          <ul className="divide-y divide-slate-100">
            {data.trainings.map((t) => (
              <li key={t.id} className="flex flex-col gap-1 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="min-w-0">
                  <Link to={`/resource-person/trainings/${t.id}`} className="font-medium text-slate-900 hover:text-amber-700 hover:underline">{t.name}</Link>
                  <p className="text-xs text-slate-500">
                    {t.start_date}{t.end_date && t.end_date !== t.start_date ? ` – ${t.end_date}` : ''}{t.venue ? ` · ${t.venue}` : ''}
                    {t.topics.length > 0 && ` · Your topic${t.topics.length > 1 ? 's' : ''}: ${t.topics.map((x) => x.name).join('; ')}`}
                  </p>
                </div>
                <div className="flex shrink-0 gap-2">
                  <Badge tone="slate">{t.participants} participants</Badge>
                  <Badge tone="amber">{t.my_evaluations} evaluations</Badge>
                </div>
              </li>
            ))}
          </ul>
        )}
      </Card>

      {r && (
        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
          <Card>
            <CardHeader title="Ratings per criterion" subtitle="Average of all evaluations (1 = poor, 5 = excellent)." />
            <ul className="space-y-2.5 p-5">
              {Object.entries(r.criteria_labels).map(([key, label]) => {
                const v = r.criteria[key]
                return (
                  <li key={key}>
                    <div className="flex justify-between text-sm"><span className="text-slate-700">{label}</span><span className="font-medium tabular-nums">{v != null ? v.toFixed(2) : '—'}</span></div>
                    <div className="mt-1 h-2 rounded-full bg-slate-100"><div className="h-2 rounded-full bg-amber-500" style={{ width: `${((v ?? 0) / 5) * 100}%` }} /></div>
                  </li>
                )
              })}
            </ul>
          </Card>
          <Card>
            <CardHeader title="What participants said" subtitle="Examples of positive and negative comments." />
            <div className="space-y-4 p-5 text-sm">
              <div>
                <p className="font-medium text-green-700">Positive</p>
                <ul className="mt-1 space-y-1.5 text-slate-700">{r.sample_comments.positive.slice(0, 5).map((c, i) => <li key={i}>“{c.text}”</li>)}</ul>
                {r.sample_comments.positive.length === 0 && <p className="text-slate-400">None yet.</p>}
              </div>
              <div>
                <p className="font-medium text-red-700">To improve</p>
                <ul className="mt-1 space-y-1.5 text-slate-700">{r.sample_comments.negative.slice(0, 5).map((c, i) => <li key={i}>“{c.text}”</li>)}</ul>
                {r.sample_comments.negative.length === 0 && <p className="text-slate-400">None yet.</p>}
              </div>
            </div>
          </Card>
        </div>
      )}
    </div>
  )
}
