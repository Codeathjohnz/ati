import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { trainingProgramsApi } from '../api/trainingPrograms'
import type { TrainingTopic } from '../types'
import { Button, Input, Select } from './ui'

const OTHER = '__other__'
const same = (a?: string | null, b?: string | null) => (a ?? '').trim().toLowerCase() === (b ?? '').trim().toLowerCase()

/**
 * A training's Resource Persons, each with the topics (and durations) they
 * deliver. Participants evaluate every RP separately — 5 RPs, 5 evaluations —
 * so each RP's evaluation lists only their own topics.
 *
 * Kept as two lists, like the API: `names` (RP order) and `topics`, where each
 * topic names its RP. Renaming an RP moves its topics along.
 */
export default function ResourcePersonsEditor({
  names,
  topics,
  onChange,
}: {
  names: string[]
  topics: TrainingTopic[]
  onChange: (names: string[], topics: TrainingTopic[]) => void
}) {
  const { data: accounts = [], isLoading: accountsLoading } = useQuery({
    queryKey: ['resource-person-accounts'],
    queryFn: trainingProgramsApi.rpAccounts,
    staleTime: 60_000,
  })
  // Rows where the officer chose to type a name (an RP who has no account).
  const [typing, setTyping] = useState<boolean[]>([])
  const isTyping = (ri: number) => !!typing[ri]
  const setTypingAt = (ri: number, v: boolean) => setTyping((t) => { const n = [...t]; n[ri] = v; return n })

  const single = names.length <= 1
  const ownerOf = (t: TrainingTopic) => (single ? names[0] ?? '' : names.find((n) => same(n, t.resource_person)))
  const unassigned = topics.map((t, i) => ({ t, i })).filter(({ t }) => !single && ownerOf(t) === undefined)

  const setTopic = (i: number, patch: Partial<TrainingTopic>) => onChange(names, topics.map((t, idx) => (idx === i ? { ...t, ...patch } : t)))
  const removeTopic = (i: number) => onChange(names, topics.filter((_, idx) => idx !== i))

  const rename = (ri: number, value: string) =>
    onChange(
      names.map((n, idx) => (idx === ri ? value : n)),
      topics.map((t) =>
        (names[ri].trim() !== '' && same(t.resource_person, names[ri])) || single ? { ...t, resource_person: value } : t,
      ),
    )

  const removeRp = (ri: number) => {
    const gone = names[ri]
    setTyping((t) => t.filter((_, idx) => idx !== ri))
    // Their topics go to "not assigned" so nothing is lost by accident.
    onChange(names.filter((_, idx) => idx !== ri), topics.map((t) => (same(t.resource_person, gone) ? { ...t, resource_person: null } : t)))
  }

  const addRp = () => {
    // When going from one RP to two, pin the existing topics to the first RP.
    const pinned = single && names[0] ? topics.map((t) => ({ ...t, resource_person: t.resource_person || names[0] })) : topics
    onChange([...names, ''], pinned)
  }

  return (
    <div className="space-y-3">
      {names.length === 0 && <p className="text-sm text-slate-500">No resource person yet.</p>}
      {!accountsLoading && accounts.length === 0 && (
        <p className="text-xs text-slate-500">No Resource Person accounts yet — the admin creates them in Users. You can still type a name with “Other”.</p>
      )}

      {names.map((name, ri) => {
        const own = topics.map((t, i) => ({ t, i })).filter(({ t }) => (single ? true : same(t.resource_person, name) && name.trim() !== ''))
        return (
          <div key={ri} className="rounded-xl border border-slate-200 bg-slate-50/60 p-3">
            <div className="flex items-center gap-2">
              <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-600 text-xs font-semibold text-white">{ri + 1}</span>
              <div className="min-w-0 flex-1">
                {isTyping(ri) ? (
                  <div className="flex items-center gap-2">
                    <div className="min-w-0 flex-1">
                      <Input
                        autoFocus
                        value={name}
                        onChange={(e) => rename(ri, e.target.value)}
                        placeholder="Resource Person's full name"
                        aria-label={`Resource person ${ri + 1}`}
                        className="bg-white font-medium"
                      />
                    </div>
                    <button type="button" className="shrink-0 text-xs text-brand-700 hover:underline" onClick={() => setTypingAt(ri, false)}>
                      Choose from list
                    </button>
                  </div>
                ) : (
                  <Select
                    value={name}
                    aria-label={`Resource person ${ri + 1}`}
                    className="bg-white font-medium"
                    onChange={(e) => {
                      if (e.target.value === OTHER) {
                        setTypingAt(ri, true)
                        if (accounts.some((a) => same(a, name))) rename(ri, '')
                      } else {
                        rename(ri, e.target.value)
                      }
                    }}
                  >
                    <option value="">{accountsLoading ? 'Loading resource persons…' : 'Choose a resource person…'}</option>
                    {name.trim() !== '' && !accounts.some((a) => same(a, name)) && <option value={name}>{name} (no account)</option>}
                    {accounts
                      .filter((a) => same(a, name) || !names.some((n, idx) => idx !== ri && same(n, a)))
                      .map((a) => <option key={a} value={same(a, name) ? name : a}>{a}</option>)}
                    <option value={OTHER}>Other — type a name (no account yet)…</option>
                  </Select>
                )}
              </div>
              <button type="button" className="shrink-0 px-1 text-xs text-red-600 hover:underline" onClick={() => removeRp(ri)}>
                Remove
              </button>
            </div>

            <div className="mt-2.5 space-y-1.5 pl-9">
              {own.map(({ t, i }) => (
                <div key={i} className="flex items-center gap-2">
                  <div className="min-w-0 flex-1">
                    <Input className="bg-white" placeholder="Topic" value={t.name} onChange={(e) => setTopic(i, { name: e.target.value })} />
                  </div>
                  <div className="w-32 shrink-0">
                    <Input className="bg-white" placeholder="Duration" value={t.duration ?? ''} onChange={(e) => setTopic(i, { duration: e.target.value })} />
                  </div>
                  <button type="button" className="text-xs text-slate-400 hover:text-red-600" aria-label="Remove topic" onClick={() => removeTopic(i)}>✕</button>
                </div>
              ))}
              <button
                type="button"
                disabled={!single && name.trim() === ''}
                className="text-xs font-medium text-brand-700 hover:underline disabled:cursor-not-allowed disabled:text-slate-400 disabled:no-underline"
                onClick={() => onChange(names, [...topics, { name: '', duration: '', resource_person: name }])}
                title={!single && name.trim() === '' ? 'Choose the resource person first' : undefined}
              >
                + Add topic{name.trim() ? ` for ${name.trim().split(' ')[0]}` : ''}
              </button>
            </div>
          </div>
        )
      })}

      {unassigned.length > 0 && (
        <div className="rounded-xl border border-amber-200 bg-amber-50 p-3">
          <p className="text-xs font-medium text-amber-900">Topics not yet assigned to a resource person — pick who delivers each:</p>
          <div className="mt-2 space-y-1.5">
            {unassigned.map(({ t, i }) => (
              <div key={i} className="flex flex-wrap items-center gap-2">
                <span className="min-w-0 flex-1 text-sm text-slate-800">
                  {t.name || <em className="text-slate-400">Untitled</em>}
                  {t.duration && <span className="ml-1.5 text-xs text-slate-500">({t.duration})</span>}
                </span>
                <div className="w-56 shrink-0">
                  <Select className="bg-white" value="" onChange={(e) => setTopic(i, { resource_person: e.target.value })}>
                    <option value="">Assign to…</option>
                    {names.filter((n) => n.trim()).map((n) => <option key={n} value={n}>{n}</option>)}
                  </Select>
                </div>
                <button type="button" className="text-xs text-slate-400 hover:text-red-600" aria-label="Remove topic" onClick={() => removeTopic(i)}>✕</button>
              </div>
            ))}
          </div>
        </div>
      )}

      <div className="flex flex-wrap items-center justify-between gap-2">
        <Button size="sm" variant="secondary" onClick={addRp}>+ Add resource person</Button>
        {names.filter((n) => n.trim()).length > 0 && (
          <p className="text-xs text-slate-500">
            Each participant fills <strong>{names.filter((n) => n.trim()).length}</strong> RP evaluation{names.filter((n) => n.trim()).length === 1 ? '' : 's'} — one per resource person, with their own topics.
          </p>
        )}
      </div>
    </div>
  )
}
