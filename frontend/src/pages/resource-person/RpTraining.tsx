import { useQuery } from '@tanstack/react-query'
import { Link, useParams } from 'react-router-dom'
import clsx from 'clsx'
import { formatDay, monitoringApi } from '../../api/monitoring'
import { extractErrorMessage } from '../../api/client'
import { Badge, Card, CardHeader, ErrorBlock, LoadingBlock } from '../../components/ui'
import { dateRange, TrainingStatusBadge } from './rpShared'

/** One of the Resource Person's trainings: status, schedule, topics and participants. */
export default function RpTraining() {
  const id = Number(useParams().id)
  const { data, isLoading, error } = useQuery({ queryKey: ['resource-person', 'training', id], queryFn: () => monitoringApi.rpTraining(id) })

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error, 'Could not load this training.')} />

  const days = Array.from(new Set(data.sessions.map((s) => s.date)))
  const mine = data.topics.filter((t) => t.mine)
  const amEnd = 8 + data.hours_per_session
  const pmEnd = 13 + data.hours_per_session
  const clock = (h: number) => `${Math.floor(h) > 12 ? Math.floor(h) - 12 : Math.floor(h)}:${h % 1 ? '30' : '00'} ${h >= 12 ? 'PM' : 'AM'}`

  return (
    <div className="space-y-5">
      <Link to="/resource-person" className="text-sm text-amber-700 hover:underline">← My trainings</Link>
      <div>
        <div className="flex flex-wrap items-center gap-2">
          <h1 className="text-xl font-semibold text-slate-900">{data.name}</h1>
          <TrainingStatusBadge status={data.status} />
        </div>
        <p className="text-sm text-slate-500">
          {dateRange(data.start_date, data.end_date)} · {data.venue || 'Venue to be announced'}{data.tmis_code ? ` · TMIS ${data.tmis_code}` : ''}
        </p>
        {data.description && <p className="mt-2 max-w-3xl text-sm text-slate-600">{data.description}</p>}
      </div>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <Card>
          <CardHeader title="Schedule" subtitle={`${days.length} day${days.length === 1 ? '' : 's'} · morning and afternoon sessions of ${data.hours_per_session} hours`} />
          {days.length === 0 ? (
            <p className="px-5 py-4 text-sm text-slate-500">The dates have not been set yet.</p>
          ) : (
            <ul className="divide-y divide-slate-100">
              {days.map((d, i) => (
                <li key={d} className="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                  <span className="font-medium text-slate-800">Day {i + 1} · {formatDay(d)}</span>
                  <span className="text-right text-xs text-slate-500">Morning 8:00 AM – {clock(amEnd)}<br />Afternoon 1:00 PM – {clock(pmEnd)}</span>
                </li>
              ))}
            </ul>
          )}
        </Card>

        <Card>
          <CardHeader
            title="Topics"
            subtitle={mine.length ? `You handle ${mine.length} of ${data.topics.length} topic${data.topics.length === 1 ? '' : 's'} (highlighted).` : 'No topics are assigned to you yet — ask the Project Officer.'}
          />
          {data.topics.length === 0 ? (
            <p className="px-5 py-4 text-sm text-slate-500">The training's topics have not been listed yet.</p>
          ) : (
            <ul className="divide-y divide-slate-100">
              {data.topics.map((t, i) => (
                <li key={i} className={clsx('px-5 py-3 text-sm', t.mine && 'bg-amber-50')}>
                  <div className="flex items-start justify-between gap-3">
                    <span className={clsx(t.mine ? 'font-medium text-slate-900' : 'text-slate-600')}>{t.name}</span>
                    {t.duration && <span className="shrink-0 text-xs text-slate-500">{t.duration}</span>}
                  </div>
                  <p className="text-xs text-slate-400">{t.mine ? 'You' : t.resource_person ?? 'Not assigned yet'}</p>
                </li>
              ))}
            </ul>
          )}
          {data.resource_persons.length > 1 && (
            <p className="border-t border-slate-100 px-5 py-2.5 text-xs text-slate-500">Resource Persons: {data.resource_persons.join(', ')}</p>
          )}
        </Card>
      </div>

      <Card>
        <CardHeader title={`Participants (${data.participants.length})`} subtitle="Your list of respondents for this training." />
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 text-xs uppercase text-slate-500">
              <tr><th className="px-5 py-2">#</th><th className="px-5 py-2">Name</th><th className="hidden px-5 py-2 sm:table-cell">Sex</th><th className="hidden px-5 py-2 md:table-cell">City / Municipality</th><th className="hidden px-5 py-2 lg:table-cell">Organization</th><th className="px-5 py-2">Status</th></tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.participants.map((p, i) => (
                <tr key={i}>
                  <td className="px-5 py-2 text-slate-400">{i + 1}</td>
                  <td className="px-5 py-2 font-medium text-slate-800">{p.name}</td>
                  <td className="hidden px-5 py-2 text-slate-600 sm:table-cell">{p.sex ?? '—'}</td>
                  <td className="hidden px-5 py-2 text-slate-600 md:table-cell">{p.city_municipality ?? '—'}</td>
                  <td className="hidden px-5 py-2 text-slate-600 lg:table-cell">{p.organization ?? '—'}</td>
                  <td className="px-5 py-2">{p.attended ? <Badge tone="green">Attended</Badge> : p.status === 'waitlisted' ? <Badge tone="amber">Waiting list</Badge> : <Badge tone="blue">Registered</Badge>}</td>
                </tr>
              ))}
              {data.participants.length === 0 && <tr><td colSpan={6} className="px-5 py-6 text-center text-sm text-slate-400">No participants yet.</td></tr>}
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  )
}
