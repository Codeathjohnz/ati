import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { traineeSelfApi } from '../../api/traineeSelf'
import { certificatesApi } from '../../api/certificates'
import { extractErrorMessage } from '../../api/client'
import { Badge, Button, Card, CardHeader, ErrorBlock, LoadingBlock } from '../../components/ui'

export default function MyTrainingHistory() {
  const { data, isLoading, error } = useQuery({
    queryKey: ['trainee', 'me', 'activity-history'],
    queryFn: traineeSelfApi.activityHistory,
  })

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error)} />

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-semibold text-slate-900">My Training History</h1>
        <p className="text-sm text-slate-500">
          Every training program you've attended. Once you've registered, attended, passed its tests, and
          filled every evaluation form it asks for, a certificate becomes available.
        </p>
      </div>

      <Card>
        <CardHeader title="Training Records" />
        <div className="divide-y divide-slate-100">
          {data.training_history.map((h) => {
            const forms = data.evaluation_forms?.[h.id] ?? []
            const done = forms.filter((f) => f.submitted).length
            return (
              <div key={h.id} className="space-y-2.5 px-5 py-3 text-sm">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <p className="font-medium text-slate-800">{h.training_program?.name}</p>
                    <p className="text-xs text-slate-500">{h.date_attended}</p>
                  </div>
                  <div className="flex items-center gap-2">
                    <Badge tone="blue">{h.chain_levels.join(', ')}</Badge>
                    <CertificateButton trainingProgramId={h.training_program_id} />
                  </div>
                </div>
                {forms.length > 0 && (
                  <div className="rounded-lg bg-slate-50 px-3 py-2">
                    <p className="mb-1.5 text-xs font-medium text-slate-500">
                      Evaluation forms · {done} of {forms.length} done
                    </p>
                    <div className="flex flex-wrap gap-2">
                      {forms.map((f) =>
                        f.submitted ? (
                          <span key={f.code} className="inline-flex items-center gap-1 rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-800">
                            ✔ {f.title}
                          </span>
                        ) : (
                          <Link
                            key={f.code}
                            to={f.code === 'rp_evaluation' ? `/trainee/training-history/${h.id}/evaluation` : `/trainee/training-history/${h.id}/forms/${f.code}`}
                            className="inline-flex items-center gap-1 rounded-full border border-brand-300 bg-white px-2.5 py-1 text-xs font-medium text-brand-700 hover:bg-brand-50"
                          >
                            ✎ Fill: {f.title}
                            {f.progress && f.progress.total > 1 && (
                              <span className="ml-0.5 rounded-full bg-brand-100 px-1.5 text-[11px] tabular-nums text-brand-800">
                                {f.progress.done} of {f.progress.total} RPs
                              </span>
                            )}
                          </Link>
                        ),
                      )}
                    </div>
                  </div>
                )}
              </div>
            )
          })}
          {data.training_history.length === 0 && (
            <p className="px-5 py-10 text-center text-sm text-slate-400">No training history on record yet.</p>
          )}
        </div>
      </Card>
    </div>
  )
}

function CertificateButton({ trainingProgramId }: { trainingProgramId: number }) {
  const [downloading, setDownloading] = useState(false)
  const [error, setError] = useState<string | null>(null)

  async function handleDownload() {
    setDownloading(true)
    setError(null)
    try {
      await certificatesApi.downloadMine(trainingProgramId)
    } catch (err) {
      setError(extractErrorMessage(err, 'Not every step of this training is complete yet.'))
    } finally {
      setDownloading(false)
    }
  }

  return (
    <div className="relative">
      <Button size="sm" onClick={handleDownload} disabled={downloading}>
        {downloading ? 'Checking…' : '🎓 Certificate'}
      </Button>
      {error && <p className="absolute right-0 top-full mt-1 w-48 text-right text-xs text-red-600">{error}</p>}
    </div>
  )
}
