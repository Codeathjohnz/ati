import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import clsx from 'clsx'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { traineeSelfApi } from '../../api/traineeSelf'
import { evaluationFormsApi } from '../../api/evaluationForms'
import { extractErrorMessage } from '../../api/client'
import { useEvaluationForms } from '../../components/EvaluationForms'
import type { EvaluationAnswers, EvaluationCode, EvaluationField } from '../../types'
import { Button, Card, CardHeader, ErrorBlock, LoadingBlock, Textarea } from '../../components/ui'

type Ratings = Record<string, number | null>

/**
 * One of the evaluation forms a training asks for (Expression of Learnings
 * and Insights, Participant's Feedback Form, Overall Training/Activity
 * Evaluation) — rendered from its definition so the wording matches the
 * paper form. Submitted once.
 */
export default function TrainingEvaluationForm() {
  const { trainingHistoryId, form: formCode } = useParams<{ trainingHistoryId: string; form: EvaluationCode }>()
  const historyId = Number(trainingHistoryId)
  const navigate = useNavigate()
  const queryClient = useQueryClient()

  const { data: forms, isLoading: loadingForms } = useEvaluationForms()
  const { data: activity, isLoading: loadingActivity } = useQuery({ queryKey: ['trainee', 'me', 'activity-history'], queryFn: traineeSelfApi.activityHistory })
  const { data: existing, isLoading: loadingExisting } = useQuery({
    queryKey: ['trainee', 'me', 'training-history', historyId, 'forms', formCode],
    queryFn: () => evaluationFormsApi.answers(historyId, formCode!),
    enabled: !!historyId && !!formCode,
  })

  const [answers, setAnswers] = useState<EvaluationAnswers>({})
  const [na, setNa] = useState<Record<string, boolean>>({})
  const [error, setError] = useState<string | null>(null)

  const def = forms?.find((f) => f.code === formCode)
  const history = activity?.training_history.find((h) => h.id === historyId)

  const submit = useMutation({
    mutationFn: () => evaluationFormsApi.submit(historyId, formCode!, answers),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['trainee', 'me'] })
      navigate('/trainee/training-history')
    },
    onError: (err) => setError(extractErrorMessage(err, 'Could not submit the form.')),
  })

  if (loadingForms || loadingActivity || loadingExisting) return <LoadingBlock />
  if (!def || !history) return <ErrorBlock message="That form or training record could not be found." />

  const program = history.training_program
  const header = (
    <div>
      <p className="text-xs font-semibold uppercase tracking-[0.14em] text-brand-700">{def.form_number ?? 'ATI-Caraga evaluation'}</p>
      <h1 className="mt-1 text-xl font-semibold text-slate-900">{def.title}</h1>
      <p className="text-sm text-slate-500">
        {program?.name}
        {program?.venue && <> · {program.venue}</>}
        {history.date_attended && <> · {history.date_attended}</>}
      </p>
    </div>
  )

  if (existing) {
    return (
      <div className="space-y-6">
        {header}
        <Card className="p-5 text-center">
          <p className="text-base font-semibold text-brand-700">You've already submitted this form. Salamat!</p>
          <p className="mt-1 text-sm text-slate-500">Submitted {new Date(existing.submitted_at).toLocaleString()}.</p>
        </Card>
        <Card>
          <CardHeader title="Your answers" />
          <div className="divide-y divide-slate-100">
            {def.fields.map((field) => <SubmittedAnswer key={field.key} field={field} value={existing.answers[field.key]} />)}
          </div>
        </Card>
        <Link to="/trainee/training-history" className="inline-block text-sm font-medium text-brand-700 underline">Back to my training history</Link>
      </div>
    )
  }

  const ratings = (key: string) => (answers[key] as Ratings | undefined) ?? {}
  const isComplete = def.fields.every((f) => {
    if (f.type === 'likert') return Object.keys(f.items).every((item) => (f.optional_items ?? []).includes(item) && na[`${f.key}.${item}`] ? true : ratings(f.key)[item] != null)
    if (!f.required) return true
    const v = answers[f.key]
    return typeof v === 'string' && v.trim() !== ''
  })

  return (
    <div className="space-y-6">
      {header}
      {error && <ErrorBlock message={error} />}

      {def.fields.map((field) => (
        <FieldCard
          key={field.key}
          field={field}
          value={answers[field.key]}
          na={na}
          onNa={(item, v) => {
            setNa({ ...na, [`${field.key}.${item}`]: v })
            setAnswers({ ...answers, [field.key]: { ...ratings(field.key), [item]: null } })
          }}
          onChange={(v) => setAnswers({ ...answers, [field.key]: v })}
        />
      ))}

      <Button className="w-full justify-center" onClick={() => { setError(null); submit.mutate() }} disabled={!isComplete || submit.isPending}>
        {submit.isPending ? 'Submitting…' : isComplete ? 'Submit' : 'Answer the required parts to submit'}
      </Button>
    </div>
  )
}

function FieldCard({
  field,
  value,
  na,
  onNa,
  onChange,
}: {
  field: EvaluationField
  value: EvaluationAnswers[string] | undefined
  na: Record<string, boolean>
  onNa: (item: string, value: boolean) => void
  onChange: (value: EvaluationAnswers[string]) => void
}) {
  const required = field.required && <span className="text-red-500"> *</span>

  if (field.type === 'text') {
    return (
      <Card className="p-5">
        <label className="mb-1.5 block text-sm font-medium text-slate-800">{field.label}{required}</label>
        <Textarea rows={field.required ? 5 : 3} value={(value as string) ?? ''} onChange={(e) => onChange(e.target.value)} />
      </Card>
    )
  }

  if (field.type === 'choice') {
    return (
      <Card className="p-5">
        <p className="mb-2 text-sm font-medium text-slate-800">{field.label}{required}</p>
        <div className="flex flex-wrap gap-2">
          {field.options.map((o) => (
            <label
              key={o}
              className={clsx(
                'cursor-pointer rounded-full border px-3.5 py-1.5 text-sm transition',
                value === o ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-300 text-slate-700 hover:border-brand-400',
              )}
            >
              <input type="radio" name={field.key} className="sr-only" checked={value === o} onChange={() => onChange(o)} />
              {o}
            </label>
          ))}
        </div>
      </Card>
    )
  }

  const ratings = (value as Ratings | undefined) ?? {}
  const scale = Object.entries(field.scale).sort(([a], [b]) => Number(a) - Number(b))

  return (
    <Card>
      <CardHeader title={<>{field.label}{required}</>} subtitle={`Rating guide: ${scale.map(([n, l]) => `${n} – ${l}`).join(', ')}`} />
      <div className="divide-y divide-slate-100">
        {Object.entries(field.items).map(([item, label]) => {
          const optional = (field.optional_items ?? []).includes(item)
          const isNa = na[`${field.key}.${item}`]
          return (
            <div key={item} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
              <span className="text-sm text-slate-700">{label}</span>
              <div className="flex items-center gap-2">
                {scale.map(([n, l]) => (
                  <label
                    key={n}
                    title={l}
                    className={clsx(
                      'flex h-8 w-8 cursor-pointer items-center justify-center rounded-full border text-sm transition',
                      !isNa && ratings[item] === Number(n) ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-300 text-slate-700 hover:border-brand-400',
                      isNa && 'opacity-40',
                    )}
                  >
                    <input
                      type="radio"
                      name={`${field.key}-${item}`}
                      className="sr-only"
                      checked={!isNa && ratings[item] === Number(n)}
                      onChange={() => { if (isNa) onNa(item, false); onChange({ ...ratings, [item]: Number(n) }) }}
                    />
                    {n}
                  </label>
                ))}
                {optional && (
                  <label className={clsx('ml-1 cursor-pointer rounded-full border px-2.5 py-1 text-xs', isNa ? 'border-slate-600 bg-slate-600 text-white' : 'border-slate-300 text-slate-500')}>
                    <input type="checkbox" className="sr-only" checked={!!isNa} onChange={(e) => onNa(item, e.target.checked)} />
                    N/A
                  </label>
                )}
              </div>
            </div>
          )
        })}
      </div>
      {field.note && <p className="border-t border-slate-100 px-5 py-2.5 text-xs text-slate-500">{field.note}</p>}
    </Card>
  )
}

/** One answer of a submitted form, read-only. */
function SubmittedAnswer({ field, value }: { field: EvaluationField; value: unknown }) {
  if (field.type === 'likert') {
    const ratings = (value as Ratings | undefined) ?? {}
    return (
      <div className="px-5 py-3 text-sm">
        <p className="font-medium text-slate-800">{field.label}</p>
        <ul className="mt-2 space-y-1">
          {Object.entries(field.items).map(([key, label]) => {
            const r = ratings[key]
            return (
              <li key={key} className="flex items-start justify-between gap-3">
                <span className="text-slate-600">{label}</span>
                <span className="shrink-0 font-medium text-slate-800">{r == null ? 'N/A' : `${r} – ${field.scale[String(r)] ?? ''}`}</span>
              </li>
            )
          })}
        </ul>
      </div>
    )
  }
  const text = typeof value === 'string' ? value : value == null ? '' : String(value)
  return (
    <div className="px-5 py-3 text-sm">
      <p className="font-medium text-slate-800">{field.label}</p>
      <p className={clsx('mt-1 whitespace-pre-line', text ? 'text-slate-700' : 'text-slate-400')}>{text || 'No answer'}</p>
    </div>
  )
}
