import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import clsx from 'clsx'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { traineeSelfApi } from '../../api/traineeSelf'
import { rpEvaluationsApi } from '../../api/rpEvaluations'
import { extractErrorMessage } from '../../api/client'
import { LIKERT_CRITERIA, type RpEvaluation, type TopicRating, type TopicMethodology, type TopicRelevance, type TopicTimeAllocation } from '../../types'
import { Button, Card, CardHeader, ErrorBlock, LoadingBlock, Textarea } from '../../components/ui'

const RELEVANCE_OPTIONS: TopicRelevance[] = ['Very Relevant', 'Somewhat relevant', 'Not at all relevant']
const TIME_OPTIONS: TopicTimeAllocation[] = ['Just right', 'Need improvement']
const METHODOLOGY_OPTIONS: TopicMethodology[] = ['Effective', 'Not Effective']

export default function EvaluationForm() {
  const { trainingHistoryId } = useParams<{ trainingHistoryId: string }>()
  const historyId = Number(trainingHistoryId)
  const navigate = useNavigate()

  const { data: activity, isLoading: loadingActivity } = useQuery({
    queryKey: ['trainee', 'me', 'activity-history'],
    queryFn: traineeSelfApi.activityHistory,
  })
  const queryClient = useQueryClient()
  const { data: status, isLoading: loadingExisting } = useQuery({
    queryKey: ['trainee', 'me', 'training-history', historyId, 'evaluation'],
    queryFn: () => rpEvaluationsApi.mine(historyId),
    enabled: !!historyId,
  })

  const history = activity?.training_history.find((h) => h.id === historyId)
  const rps = useMemo(() => status?.resource_persons ?? [], [status])

  // One evaluation per Resource Person: start with the first one not yet evaluated.
  const [selected, setSelected] = useState<number | null>(null)
  const current = selected ?? Math.max(0, rps.findIndex((r) => !r.submitted))
  const rp = rps[current]
  const topics = useMemo(() => rp?.topics ?? [], [rp])

  const [topicRatings, setTopicRatings] = useState<Partial<TopicRating>[]>([])
  const [likert, setLikert] = useState<Record<string, number>>({})
  const [liked, setLiked] = useState('')
  const [disliked, setDisliked] = useState('')
  const [remarks, setRemarks] = useState('')
  const [error, setError] = useState<string | null>(null)

  // A fresh form for each RP.
  useEffect(() => {
    setTopicRatings(topics.map((t) => ({ topic: t.name })))
    setLikert({})
    setLiked('')
    setDisliked('')
    setRemarks('')
    setError(null)
  }, [topics, current])

  const submitMutation = useMutation({
    mutationFn: () =>
      rpEvaluationsApi.submit(historyId, {
        resource_person: rp?.name ?? null,
        topic_ratings: topicRatings as TopicRating[],
        clarity_objectives: likert.clarity_objectives,
        topic_organization: likert.topic_organization,
        clarity_presentation: likert.clarity_presentation,
        instructional_aids_quality: likert.instructional_aids_quality,
        teaching_ability: likert.teaching_ability,
        question_answering_ability: likert.question_answering_ability,
        participant_interest: likert.participant_interest,
        time_management: likert.time_management,
        topic_ending: likert.topic_ending,
        overall_satisfaction: likert.overall_satisfaction,
        liked_about_rp: liked || null,
        disliked_about_rp: disliked || null,
        other_remarks: remarks || null,
      }),
    onSuccess: async () => {
      queryClient.invalidateQueries({ queryKey: ['trainee', 'me', 'activity-history'] })
      const fresh = await queryClient.fetchQuery({
        queryKey: ['trainee', 'me', 'training-history', historyId, 'evaluation'],
        queryFn: () => rpEvaluationsApi.mine(historyId),
      })
      const next = fresh.resource_persons.findIndex((r) => !r.submitted)
      if (next === -1) {
        navigate('/trainee/training-history')
      } else {
        setSelected(next) // on to the next Resource Person
        window.scrollTo({ top: 0, behavior: 'smooth' })
      }
    },
    onError: (err) => setError(extractErrorMessage(err, 'Could not submit your evaluation.')),
  })

  if (loadingActivity || loadingExisting) return <LoadingBlock />
  if (!history || !rp) return <ErrorBlock message="That training record could not be found." />

  const done = rps.filter((r) => r.submitted).length
  const header = (
    <div className="space-y-3">
      <div>
        <h1 className="text-xl font-semibold text-slate-900">Resource Person Evaluation Form</h1>
        <p className="text-sm text-slate-500">
          {history.training_program?.name}
          {history.date_attended && <> &middot; {history.date_attended}</>}
        </p>
      </div>
      {rps.length > 1 && (
        <div className="rounded-xl border border-slate-200 bg-white p-3">
          <p className="mb-2 text-xs font-medium text-slate-500">
            This training had {rps.length} resource persons — evaluate each one ({done} of {rps.length} done)
          </p>
          <div className="flex flex-wrap gap-2" role="tablist">
            {rps.map((r, i) => (
              <button
                key={r.name ?? i}
                type="button"
                role="tab"
                aria-selected={i === current}
                onClick={() => setSelected(i)}
                className={clsx(
                  'inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm transition',
                  i === current
                    ? 'border-brand-600 bg-brand-600 text-white'
                    : r.submitted
                      ? 'border-green-200 bg-green-50 text-green-800'
                      : 'border-slate-300 bg-white text-slate-700 hover:border-brand-400',
                )}
              >
                {r.submitted ? '✔' : <span className="text-xs opacity-70">{i + 1}</span>} {r.name}
              </button>
            ))}
          </div>
        </div>
      )}
    </div>
  )

  if (rp.submitted) {
    // Their own evaluation of this RP (an older whole-training evaluation has no RP name).
    const mine =
      status?.evaluations.find((e) => (e.resource_person ?? '').toLowerCase() === (rp.name ?? '').toLowerCase()) ??
      status?.evaluations.find((e) => !e.resource_person)
    return (
      <div className="space-y-6">
        {header}
        <Card className="p-5 text-center">
          <p className="text-base font-semibold text-brand-700">You've already evaluated {rp.name ?? 'the resource person'}.</p>
          <p className="mt-1 text-sm text-slate-500">
            {done === rps.length ? `Thank you for your feedback on ${history.training_program?.name}.` : 'Pick another resource person above to continue.'}
          </p>
        </Card>
        {mine && <SubmittedRpEvaluation evaluation={mine} />}
      </div>
    )
  }

  const topicsComplete = topicRatings.every((t) => t.relevance && t.time_allocation && t.methodology)
  const likertComplete = LIKERT_CRITERIA.every((c) => likert[c.key] != null)
  const canSubmit = topicsComplete && likertComplete && !submitMutation.isPending

  function updateTopic(i: number, patch: Partial<TopicRating>) {
    setTopicRatings((rows) => rows.map((r, idx) => (idx === i ? { ...r, ...patch } : r)))
  }

  return (
    <div className="space-y-6">
      {header}

      {rp.name && (
        <div className="flex items-center gap-3 rounded-xl bg-brand-50 px-4 py-3 ring-1 ring-brand-100">
          <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-600 text-sm font-semibold text-white">
            {rp.name.replace(/^(Dr|Engr|Mr|Ms|Mrs|Prof)\.?\s+/i, '').charAt(0)}
          </span>
          <div>
            <p className="text-xs text-brand-800">Resource Person</p>
            <p className="font-semibold text-slate-900">{rp.name}</p>
          </div>
        </div>
      )}

      {error && <ErrorBlock message={error} />}

      {topics.length > 0 && (
        <Card>
          <CardHeader
            title="Topics Discussed"
            subtitle="Relevance, time allocation, and effectiveness of the methodology used by the resource person."
          />
          <div className="divide-y divide-slate-100">
            {topics.map((topic, i) => (
              <div key={topic.name} className="space-y-3 px-5 py-4">
                <p className="text-sm font-medium text-slate-800">
                  {topic.name}
                  {topic.duration && <span className="ml-2 text-xs text-slate-400">({topic.duration})</span>}
                </p>

                <RadioRow name={`topic-${i}-relevance`} label="Relevance" options={RELEVANCE_OPTIONS} value={topicRatings[i]?.relevance} onChange={(v) => updateTopic(i, { relevance: v })} />
                <RadioRow name={`topic-${i}-time`} label="Time Allocation" options={TIME_OPTIONS} value={topicRatings[i]?.time_allocation} onChange={(v) => updateTopic(i, { time_allocation: v })} />
                {topicRatings[i]?.time_allocation === 'Need improvement' && (
                  <input
                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                    placeholder="Suggested time allocation"
                    value={topicRatings[i]?.suggested_time ?? ''}
                    onChange={(e) => updateTopic(i, { suggested_time: e.target.value })}
                  />
                )}
                <RadioRow name={`topic-${i}-methodology`} label="Methodology Used" options={METHODOLOGY_OPTIONS} value={topicRatings[i]?.methodology} onChange={(v) => updateTopic(i, { methodology: v })} />
                {topicRatings[i]?.methodology === 'Not Effective' && (
                  <input
                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                    placeholder="Suggested methodology"
                    value={topicRatings[i]?.suggested_methodology ?? ''}
                    onChange={(e) => updateTopic(i, { suggested_methodology: e.target.value })}
                  />
                )}
              </div>
            ))}
          </div>
        </Card>
      )}

      <Card>
        <CardHeader title="Level of Satisfaction" subtitle="Rating Guide: 1 - Poor, 2 - Fair, 3 - Satisfactory, 4 - Very Satisfactory, 5 - Excellent" />
        <div className="divide-y divide-slate-100">
          {LIKERT_CRITERIA.map((c) => (
            <div key={c.key} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
              <span className="text-sm text-slate-700">{c.label}</span>
              <div className="flex gap-2">
                {[1, 2, 3, 4, 5].map((n) => (
                  <label key={n} className="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full border border-slate-300 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-600 has-[:checked]:text-white">
                    <input
                      type="radio"
                      name={c.key}
                      className="sr-only"
                      checked={likert[c.key] === n}
                      onChange={() => setLikert({ ...likert, [c.key]: n })}
                    />
                    {n}
                  </label>
                ))}
              </div>
            </div>
          ))}
        </div>
      </Card>

      <Card className="space-y-4 p-5">
        <div>
          <label className="mb-1 block text-sm font-medium text-slate-700">What did you like about the resource person?</label>
          <Textarea rows={2} value={liked} onChange={(e) => setLiked(e.target.value)} />
        </div>
        <div>
          <label className="mb-1 block text-sm font-medium text-slate-700">What did you not like about the resource person?</label>
          <Textarea rows={2} value={disliked} onChange={(e) => setDisliked(e.target.value)} />
        </div>
        <div>
          <label className="mb-1 block text-sm font-medium text-slate-700">Other remarks</label>
          <Textarea rows={2} value={remarks} onChange={(e) => setRemarks(e.target.value)} />
        </div>
      </Card>

      <Button className="w-full justify-center" onClick={() => submitMutation.mutate()} disabled={!canSubmit}>
        {submitMutation.isPending
          ? 'Submitting…'
          : rps.length > 1 && done < rps.length - 1
            ? `Submit & evaluate the next resource person`
            : 'Submit Evaluation'}
      </Button>
    </div>
  )
}

function RadioRow<T extends string>({ name, label, options, value, onChange }: { name: string; label: string; options: T[]; value: T | undefined; onChange: (v: T) => void }) {
  return (
    <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
      <span className="w-36 shrink-0 text-xs font-medium text-slate-500">{label}</span>
      {options.map((opt) => (
        <label key={opt} className="flex cursor-pointer items-center gap-1.5 text-sm text-slate-700">
          <input type="radio" name={name} checked={value === opt} onChange={() => onChange(opt)} className="text-brand-600 focus:ring-brand-500" />
          {opt}
        </label>
      ))}
    </div>
  )
}

const LIKERT_LABELS: Record<number, string> = { 5: 'Excellent', 4: 'Very Satisfactory', 3: 'Satisfactory', 2: 'Fair', 1: 'Poor' }

/** A submitted RP evaluation, read-only — so the trainee can see what they answered. */
function SubmittedRpEvaluation({ evaluation }: { evaluation: RpEvaluation }) {
  const values = evaluation as unknown as Record<string, number | null>
  return (
    <Card>
      <CardHeader title="Your answers" subtitle={evaluation.created_at ? `Submitted ${new Date(evaluation.created_at).toLocaleString()}` : undefined} />
      {evaluation.topic_ratings?.length > 0 && (
        <div className="border-b border-slate-100 px-5 py-3 text-sm">
          <p className="font-medium text-slate-800">Topics</p>
          <ul className="mt-2 space-y-2">
            {evaluation.topic_ratings.map((t, i) => (
              <li key={i} className="rounded-lg bg-slate-50 px-3 py-2">
                <p className="font-medium text-slate-700">{t.topic}</p>
                <p className="text-xs text-slate-500">
                  {t.relevance} · Time: {t.time_allocation}{t.suggested_time ? ` (${t.suggested_time})` : ''} · Methodology: {t.methodology}
                  {t.suggested_methodology ? ` (${t.suggested_methodology})` : ''}
                </p>
              </li>
            ))}
          </ul>
        </div>
      )}
      <ul className="space-y-1 border-b border-slate-100 px-5 py-3 text-sm">
        {LIKERT_CRITERIA.map((c) => (
          <li key={c.key} className="flex items-start justify-between gap-3">
            <span className="text-slate-600">{c.label}</span>
            <span className="shrink-0 font-medium text-slate-800">
              {values[c.key] == null ? '—' : `${values[c.key]} – ${LIKERT_LABELS[values[c.key] as number] ?? ''}`}
            </span>
          </li>
        ))}
      </ul>
      {[
        ['What you liked', evaluation.liked_about_rp],
        ['What could be improved', evaluation.disliked_about_rp],
        ['Other remarks', evaluation.other_remarks],
      ].map(([label, text]) => (
        <div key={label} className="px-5 py-2 text-sm">
          <p className="text-xs uppercase tracking-wide text-slate-400">{label}</p>
          <p className={clsx('whitespace-pre-line', text ? 'text-slate-700' : 'text-slate-400')}>{text || 'No answer'}</p>
        </div>
      ))}
    </Card>
  )
}
