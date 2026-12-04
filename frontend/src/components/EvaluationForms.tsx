import { useState } from 'react'
import clsx from 'clsx'
import { useQuery } from '@tanstack/react-query'
import { evaluationFormsApi } from '../api/evaluationForms'
import { extractErrorMessage } from '../api/client'
import type { EvaluationCode, EvaluationSummary, TrainingProgram } from '../types'
import { Badge, Button, ErrorBlock, LoadingBlock } from './ui'

/** The forms in checklist order, cached — they never change at runtime. */
export function useEvaluationForms() {
  return useQuery({ queryKey: ['evaluation-forms'], queryFn: evaluationFormsApi.definitions, staleTime: Infinity })
}

/**
 * The Project Officer's checklist: which of the four ATI evaluation forms
 * this training's participants must fill. Not every activity needs all of
 * them — e.g. the Participant's Feedback Form is for briefings, seminars and
 * meetings rather than trainings.
 */
export function EvaluationChecklist({ value, onChange }: { value: EvaluationCode[]; onChange: (codes: EvaluationCode[]) => void }) {
  const { data: forms, isLoading } = useEvaluationForms()
  if (isLoading || !forms) return <LoadingBlock />

  const toggle = (code: EvaluationCode) =>
    onChange(forms.map((f) => f.code).filter((c) => (c === code ? !value.includes(c) : value.includes(c))))

  return (
    <div className="space-y-2">
      <div className="grid gap-2 sm:grid-cols-2">
        {forms.map((f) => {
          const on = value.includes(f.code)
          return (
            <label
              key={f.code}
              className={clsx(
                'flex cursor-pointer gap-2.5 rounded-lg border p-3 transition',
                on ? 'border-brand-500 bg-brand-50/60 ring-1 ring-brand-500' : 'border-slate-200 hover:border-slate-300',
              )}
            >
              <input
                type="checkbox"
                checked={on}
                onChange={() => toggle(f.code)}
                className="mt-0.5 h-4 w-4 shrink-0 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
              />
              <span className="min-w-0">
                <span className="block text-sm font-medium leading-snug text-slate-800">{f.title}</span>
                <span className="mt-0.5 block text-xs leading-snug text-slate-500">{f.description}</span>
                {f.form_number && <span className="mt-1 block text-[11px] uppercase tracking-wide text-slate-400">{f.form_number}</span>}
              </span>
            </label>
          )
        })}
      </div>
      <p className="text-xs text-slate-500">
        {value.length === 0
          ? 'No forms ticked — participants won’t be asked to evaluate this training.'
          : `Participants fill ${value.length} ${value.length === 1 ? 'form' : 'forms'} after the training. Their certificate is released once all ticked forms are submitted.`}
      </p>
    </div>
  )
}

/**
 * Officer view for one training: the checklist, who has submitted each
 * form, and per form the average ratings and the written answers.
 */
export function EvaluationResults({ program, onEdit }: { program: TrainingProgram; onEdit: () => void }) {
  const { data, isLoading, error } = useQuery({
    queryKey: ['training-programs', program.id, 'evaluations'],
    queryFn: () => evaluationFormsApi.summary(program.id),
  })
  const [open, setOpen] = useState<EvaluationCode | null>(null)

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error)} />

  if (data.required.length === 0) {
    return (
      <div className="space-y-3 py-6 text-center">
        <p className="text-sm text-slate-600">This training doesn’t ask participants for any evaluation form.</p>
        <Button size="sm" onClick={onEdit}>Choose forms</Button>
      </div>
    )
  }

  const short = (code: EvaluationCode) => data.forms.find((f) => f.code === code)?.title ?? code
  const online = data.participants.filter((p) => !p.imported)
  const imported = data.participants.length - online.length
  const complete = online.filter((p) => data.required.every((c) => p.forms[c])).length

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Checklist</p>
          <div className="mt-1.5 flex flex-wrap gap-1.5">
            {data.required.map((c) => <Badge key={c} tone="blue">{short(c)}</Badge>)}
          </div>
        </div>
        <Button size="sm" variant="secondary" onClick={onEdit}>Change checklist</Button>
      </div>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {data.forms.map((f) => (
          <button
            key={f.code}
            type="button"
            onClick={() => setOpen(open === f.code ? null : f.code)}
            className={clsx(
              'rounded-xl border p-3 text-left transition',
              open === f.code ? 'border-brand-500 bg-brand-50 ring-1 ring-brand-500' : 'border-slate-200 bg-white hover:border-slate-300',
            )}
          >
            <p className="text-xs font-medium leading-snug text-slate-600">{f.title}</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums text-slate-900">
              {f.submitted}<span className="text-sm font-normal text-slate-400"> / {f.total}</span>
            </p>
            <Progress value={f.total ? f.submitted / f.total : 0} />
            <p className="mt-1.5 text-[11px] text-brand-700">{open === f.code ? 'Hide answers' : 'View answers'}</p>
          </button>
        ))}
      </div>

      {open && <FormAnswers form={data.forms.find((f) => f.code === open)!} />}

      <div>
        <p className="mb-2 text-sm text-slate-600">
          <strong className="text-slate-900">{complete}</strong> of {online.length} participants have submitted every form.
          {imported > 0 && (
            <span className="text-slate-500"> {imported} imported {imported === 1 ? 'participant' : 'participants'} evaluated on paper (from the dataset) and {imported === 1 ? 'isn’t' : 'aren’t'} counted.</span>
          )}
        </p>
        <div className="max-h-96 overflow-auto rounded-lg border border-slate-200">
          <table className="min-w-full text-sm">
            <thead className="sticky top-0 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
              <tr>
                <th className="px-3 py-2">Participant</th>
                {data.required.map((c) => <th key={c} className="px-3 py-2 text-center">{data.forms.find((f) => f.code === c)?.title.replace(/ Form$/, '')}</th>)}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.participants.map((p) => (
                <tr key={p.training_history_id} className={p.imported ? 'bg-slate-50/70' : undefined}>
                  <td className="px-3 py-2 text-slate-800">
                    {p.name}
                    {p.imported && <span className="ml-1.5 text-[11px] text-violet-600">imported</span>}
                  </td>
                  {data.required.map((c) => (
                    <td key={c} className="px-3 py-2 text-center">
                      {p.imported ? (
                        <span className="text-[11px] text-slate-400" title="Evaluated on paper — no online account">paper</span>
                      ) : p.forms[c] ? (
                        <span className="text-green-600" title="Submitted">✔</span>
                      ) : (
                        <span className="text-slate-300" title="Not yet">—</span>
                      )}
                    </td>
                  ))}
                </tr>
              ))}
              {data.participants.length === 0 && (
                <tr><td colSpan={data.required.length + 1} className="px-3 py-8 text-center text-slate-400">No one has attended this training yet.</td></tr>
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  )
}

function Progress({ value }: { value: number }) {
  return (
    <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
      <div className={clsx('h-full rounded-full', value >= 1 ? 'bg-green-500' : 'bg-brand-500')} style={{ width: `${Math.round(value * 100)}%` }} />
    </div>
  )
}

function FormAnswers({ form }: { form: EvaluationSummary['forms'][number] }) {
  const byRp = form.by_resource_person ?? []
  const [rpIndex, setRpIndex] = useState(0)

  // RP evaluation with several RPs: each RP's results on their own tab.
  if (byRp.length > 1) {
    const rp = byRp[Math.min(rpIndex, byRp.length - 1)]
    return (
      <div className="space-y-4 rounded-xl border border-slate-200 bg-slate-50/60 p-4">
        <div>
          <p className="text-sm font-semibold text-slate-800">{form.title} — one per resource person</p>
          <p className="text-xs text-slate-500">{form.submitted} participant{form.submitted === 1 ? ' has' : 's have'} evaluated all {byRp.length} resource persons.</p>
        </div>
        <div className="flex flex-wrap gap-2" role="tablist">
          {byRp.map((r, i) => (
            <button
              key={r.name}
              type="button"
              role="tab"
              aria-selected={r === rp}
              onClick={() => setRpIndex(i)}
              className={clsx(
                'rounded-full border px-3 py-1 text-sm transition',
                r === rp ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-300 bg-white text-slate-700 hover:border-brand-400',
              )}
            >
              {r.name} <span className={clsx('ml-1 text-xs tabular-nums', r === rp ? 'text-brand-100' : 'text-slate-400')}>{r.submitted}</span>
            </button>
          ))}
        </div>
        {rp.submitted === 0 ? (
          <p className="rounded-lg bg-white px-4 py-6 text-center text-sm text-slate-500">No one has evaluated {rp.name} yet.</p>
        ) : (
          <Results ratings={rp.ratings} texts={rp.texts} choices={[]} heading={`${rp.name} — ${rp.submitted} ${rp.submitted === 1 ? 'evaluation' : 'evaluations'}`} />
        )}
      </div>
    )
  }

  if (form.submitted === 0) {
    return <p className="rounded-lg bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">No one has submitted the {form.title} yet.</p>
  }

  return (
    <div className="space-y-4 rounded-xl border border-slate-200 bg-slate-50/60 p-4">
      <Results ratings={form.ratings} texts={form.texts} choices={form.choices} heading={`${form.title} — ${form.submitted} ${form.submitted === 1 ? 'response' : 'responses'}`} />
    </div>
  )
}

function Results({
  ratings,
  texts,
  choices,
  heading,
}: {
  ratings: EvaluationSummary['forms'][number]['ratings']
  texts: EvaluationSummary['forms'][number]['texts']
  choices: EvaluationSummary['forms'][number]['choices']
  heading: string
}) {
  const form = { ratings, texts, choices }
  return (
    <div className="space-y-4">
      <p className="text-sm font-semibold text-slate-800">{heading}</p>

      {form.choices.map((c) => (
        <div key={c.label}>
          <p className="mb-1 text-xs font-medium text-slate-500">{c.label}</p>
          <div className="flex flex-wrap gap-2">
            {c.counts.map((o) => <Badge key={o.option} tone={o.count ? 'green' : 'slate'}>{o.option}: {o.count}</Badge>)}
          </div>
        </div>
      ))}

      {form.ratings.length > 0 && (
        <div>
          <p className="mb-1 text-xs font-medium text-slate-500">Average rating (out of 5)</p>
          <div className="grid gap-x-6 gap-y-1.5 sm:grid-cols-2">
            {form.ratings.map((r) => (
              <div key={r.label} className="flex items-center gap-2 text-sm">
                <span className="min-w-0 flex-1 truncate text-slate-700" title={r.label}>{r.label}</span>
                <div className="h-1.5 w-24 overflow-hidden rounded-full bg-slate-200">
                  <div className={clsx('h-full', (r.average ?? 0) < 3 ? 'bg-amber-500' : 'bg-brand-500')} style={{ width: `${((r.average ?? 0) / 5) * 100}%` }} />
                </div>
                <span className="w-9 text-right tabular-nums text-slate-900">{r.average?.toFixed(2) ?? 'N/A'}</span>
              </div>
            ))}
          </div>
        </div>
      )}

      {form.texts.map((t) => (
        <details key={t.label} className="rounded-lg bg-white p-3 ring-1 ring-slate-200">
          <summary className="cursor-pointer text-sm font-medium text-slate-700">{t.label} <span className="text-slate-400">({t.answers.length})</span></summary>
          <ul className="mt-2 space-y-1.5 text-sm text-slate-600">
            {t.answers.map((a, i) => <li key={i} className="border-l-2 border-slate-200 pl-2">{a}</li>)}
          </ul>
        </details>
      ))}
    </div>
  )
}
