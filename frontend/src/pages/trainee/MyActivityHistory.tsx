import { Link } from 'react-router-dom'
import { CompetencyLevelBadge } from '../../components/CompetencyAnalysis'
import { useQuery } from '@tanstack/react-query'
import { traineeSelfApi } from '../../api/traineeSelf'
import { extractErrorMessage } from '../../api/client'
import { Badge, Card, CardHeader, ChainLevelStatusBadge, ComplianceBadge, ErrorBlock, LoadingBlock } from '../../components/ui'

export default function MyActivityHistory() {
  const { data, isLoading, error } = useQuery({ queryKey: ['trainee', 'me', 'activity-history'], queryFn: traineeSelfApi.activityHistory })

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error)} />

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-semibold text-slate-900">My Complete Activity Record</h1>
        <p className="text-sm text-slate-500">Full view of your training participation and compliance history.</p>
      </div>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader title="Document Compliance" action={<ComplianceBadge status={data.document_compliance.overall_status} />} />
          <div className="divide-y divide-slate-100">
            {data.document_compliance.per_training.map((e) => (
              <div key={e.training_history_id} className="flex items-center justify-between px-5 py-3 text-sm">
                <span className="text-slate-700">{e.training_program_name}</span>
                <ComplianceBadge status={e.overall_status} />
              </div>
            ))}
          </div>
        </Card>

        <Card>
          <CardHeader
            title="Competency Gap Analysis"
            subtitle="A chain level shows a gap if any commodity you trained in still needs a required training there."
          />
          <div className="divide-y divide-slate-100">
            {data.competency_gaps.chain_levels.map((l) => (
              <div key={l.chain_level} className={`flex items-center justify-between px-5 py-3 text-sm ${l.required ? '' : 'text-slate-400'}`}>
                <span className={l.required ? 'text-slate-700' : ''}>{l.chain_level}</span>
                <ChainLevelStatusBadge completed={l.completed} status={l.status} />
              </div>
            ))}
          </div>
          {(data.competency_gaps.commodities ?? []).length > 0 && (
            <div className="border-t border-slate-100 px-5 py-3">
              <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">By commodity</p>
              <ul className="mt-2 space-y-1.5 text-sm">
                {data.competency_gaps.commodities!.map((c) => (
                  <li key={c.id} className="flex flex-wrap items-center justify-between gap-2">
                    <span className="text-slate-700">
                      {c.name} <span className="text-xs text-slate-400">· {c.completed_count} of {c.required_count} required trainings</span>
                    </span>
                    <CompetencyLevelBadge level={c.competency_level} />
                  </li>
                ))}
              </ul>
              <Link to="/trainee" className="mt-3 inline-block text-xs font-medium text-brand-700 underline">
                See which trainings are missing →
              </Link>
            </div>
          )}
        </Card>
      </div>

      <Card>
        <CardHeader title="Activity Log" />
        <div className="divide-y divide-slate-100">
          {data.activity_log.map((log) => (
            <div key={log.id} className="flex flex-col gap-0.5 px-4 py-3 text-sm sm:flex-row sm:items-start sm:justify-between sm:gap-4 sm:px-5">
              <p className="text-slate-800">{log.description ?? log.action}</p>
              <span className="shrink-0 text-xs text-slate-400">{new Date(log.created_at).toLocaleString()}</span>
            </div>
          ))}
          {data.activity_log.length === 0 && <p className="px-5 py-8 text-center text-sm text-slate-400">No activity recorded yet.</p>}
        </div>
      </Card>

      <Card>
        <CardHeader title="Training Confirmations" />
        <div className="divide-y divide-slate-100">
          {data.confirmations.map((c) => (
            <div key={c.id} className="flex items-center justify-between px-5 py-3 text-sm">
              <span className="text-slate-800">{c.training_program?.name}</span>
              <Badge tone={c.status === 'confirmed' ? 'green' : c.status === 'declined' ? 'red' : 'amber'}>{c.status}</Badge>
            </div>
          ))}
        </div>
      </Card>
    </div>
  )
}
