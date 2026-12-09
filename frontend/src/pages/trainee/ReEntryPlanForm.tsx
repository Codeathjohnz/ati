import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { documentsApi } from '../../api/documents'
import { extractErrorMessage } from '../../api/client'
import { Button, Card, CardHeader, ErrorBlock, LoadingBlock, ReviewStatusBadge, Textarea } from '../../components/ui'

/**
 * Trainee: the Re-Entry Plan filled in online instead of uploaded. Once
 * submitted it is read-only until the Project Officer sends it back for
 * revision; an approved plan can't be changed.
 */
export default function ReEntryPlanForm() {
  const historyId = Number(useParams().trainingHistoryId)
  const queryClient = useQueryClient()
  const { data, isLoading, error } = useQuery({
    queryKey: ['trainee', 'me', 're-entry-plan', historyId],
    queryFn: () => documentsApi.myReEntryPlan(historyId),
  })
  const [answers, setAnswers] = useState<Record<string, string> | null>(null)
  const [editing, setEditing] = useState(false)
  const [submitError, setSubmitError] = useState<string | null>(null)

  const submit = useMutation({
    mutationFn: () => documentsApi.submitReEntryPlan(historyId, answers ?? {}),
    onSuccess: () => {
      setEditing(false)
      setSubmitError(null)
      queryClient.invalidateQueries({ queryKey: ['trainee', 'me'] })
    },
    onError: (err) => setSubmitError(extractErrorMessage(err, 'Could not submit your Re-Entry Plan.')),
  })

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error, 'Could not load your Re-Entry Plan.')} />

  const questions = Object.entries(data.questions)
  const current = answers ?? data.answers ?? {}
  const canRevise = data.submitted && data.review_status === 'needs_revision'
  const uploadedOnly = data.uploaded && !data.answers
  const showForm = (!data.submitted || editing || (uploadedOnly && data.review_status !== 'approved')) && !(uploadedOnly && data.review_status === 'approved')
  const complete = questions.every(([key]) => (current[key] ?? '').trim() !== '')

  return (
    <div className="mx-auto max-w-2xl space-y-5">
      <div>
        <Link to="/trainee/documents" className="text-sm text-brand-700 hover:underline">← Back to My Documents</Link>
        <h1 className="mt-2 text-xl font-semibold text-slate-900">Re-Entry Plan</h1>
        <p className="text-sm text-slate-500">
          How you'll apply what you learned once you're back on your farm or in your work. Your Project Officer reviews it.
        </p>
      </div>

      <Card>
        <CardHeader
          title={showForm ? 'Your plan' : 'Your submitted plan'}
          subtitle={data.date_submitted && !showForm ? `Submitted ${data.date_submitted}` : undefined}
          action={data.submitted ? <ReviewStatusBadge submitted status={data.review_status ?? 'pending'} /> : undefined}
        />
        {canRevise && !editing && data.remarks && (
          <p className="border-b border-slate-100 bg-red-50 px-5 py-3 text-sm text-red-700">Project Officer's note: {data.remarks}</p>
        )}
        <div className="space-y-4 px-5 py-4">
          {uploadedOnly && data.review_status === 'approved' && (
            <p className="text-sm text-slate-600">You submitted your Re-Entry Plan as an uploaded file, and it has been approved.</p>
          )}
          {!(uploadedOnly && data.review_status === 'approved') && questions.map(([key, label], i) => (
            <div key={key}>
              <p className="text-sm font-medium text-slate-800">{i + 1}. {label}</p>
              {showForm ? (
                <Textarea
                  rows={3}
                  className="mt-1.5"
                  value={current[key] ?? ''}
                  onChange={(e) => setAnswers({ ...current, [key]: e.target.value })}
                />
              ) : (
                <p className="mt-1 whitespace-pre-line rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700">{current[key]}</p>
              )}
            </div>
          ))}
          {submitError && <ErrorBlock message={submitError} />}
          {showForm ? (
            <div className="flex flex-wrap gap-2">
              <Button disabled={!complete || submit.isPending} onClick={() => submit.mutate()}>
                {submit.isPending ? 'Submitting…' : 'Submit Re-Entry Plan'}
              </Button>
              {editing && <Button variant="secondary" onClick={() => { setEditing(false); setAnswers(null) }}>Cancel</Button>}
            </div>
          ) : canRevise ? (
            <Button onClick={() => setEditing(true)}>Revise my plan</Button>
          ) : null}
        </div>
      </Card>
    </div>
  )
}
