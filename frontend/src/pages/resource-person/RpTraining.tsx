import { useQuery } from '@tanstack/react-query'
import { Link, useParams } from 'react-router-dom'
import { monitoringApi } from '../../api/monitoring'
import { extractErrorMessage } from '../../api/client'
import { Badge, Card, CardHeader, ErrorBlock, LoadingBlock } from '../../components/ui'

/** One of the Resource Person's trainings: its list of participants. */
export default function RpTraining() {
  const id = Number(useParams().id)
  const { data, isLoading, error } = useQuery({ queryKey: ['resource-person', 'training', id], queryFn: () => monitoringApi.rpTraining(id) })

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error, 'Could not load this training.')} />

  return (
    <div className="space-y-5">
      <Link to="/resource-person" className="text-sm text-amber-700 hover:underline">← My trainings</Link>
      <div>
        <h1 className="text-xl font-semibold text-slate-900">{data.name}</h1>
        <p className="text-sm text-slate-500">{data.start_date}{data.end_date && data.end_date !== data.start_date ? ` – ${data.end_date}` : ''}{data.venue ? ` · ${data.venue}` : ''}</p>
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
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  )
}
