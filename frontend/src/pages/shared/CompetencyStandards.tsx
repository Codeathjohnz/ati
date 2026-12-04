import { useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { competencyStandardsApi, type CoursePayload, type StandardCommodity, type StandardCourse } from '../../api/competencyStandards'
import { extractErrorMessage } from '../../api/client'
import type { ChainLevel } from '../../types'
import { Badge, Button, Card, ErrorBlock, Field, Input, LoadingBlock, Modal, Select } from '../../components/ui'

const LEVELS: ChainLevel[] = ['Production', 'Post-Harvest', 'Processing', 'Marketing', 'Consumption']

/**
 * Officers/admins maintain the competency standards the gap analysis runs on:
 * per commodity, its courses at each chain level and whether each is required.
 */
export default function CompetencyStandards() {
  const queryClient = useQueryClient()
  const { data, isLoading, error } = useQuery({ queryKey: ['competency-standards'], queryFn: competencyStandardsApi.list })
  const [search, setSearch] = useState('')
  const [editing, setEditing] = useState<{ course?: StandardCourse; commodity: StandardCommodity } | null>(null)
  const [commodityForm, setCommodityForm] = useState<{ commodity?: StandardCommodity } | null>(null)
  const [deleting, setDeleting] = useState<{ kind: 'commodity'; item: StandardCommodity } | { kind: 'course'; item: StandardCourse } | null>(null)
  const [actionError, setActionError] = useState<string | null>(null)

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['competency-standards'] })
    queryClient.invalidateQueries({ queryKey: ['competency-gaps'] })
  }

  const toggle = useMutation({
    mutationFn: ({ course, commodity }: { course: StandardCourse; commodity: StandardCommodity }) =>
      competencyStandardsApi.updateCourse(course.id, { commodity_id: commodity.id, name: course.name, chain_level: course.chain_level, is_required: !course.is_required }),
    onSuccess: () => { setActionError(null); refresh() },
    onError: (e) => setActionError(extractErrorMessage(e)),
  })

  const remove = useMutation({
    mutationFn: (target: NonNullable<typeof deleting>) =>
      target.kind === 'commodity' ? competencyStandardsApi.removeCommodity(target.item.id) : competencyStandardsApi.removeCourse(target.item.id),
    onSuccess: () => { setDeleting(null); setActionError(null); refresh() },
    onError: (e) => { setDeleting(null); setActionError(extractErrorMessage(e)) },
  })

  const commodities = useMemo(() => {
    const q = search.trim().toLowerCase()
    return (data?.data ?? []).filter((c) => !q || c.name.toLowerCase().includes(q) || c.courses.some((x) => x.name.toLowerCase().includes(q)))
  }, [data, search])

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error)} />

  const totals = data.data.reduce((t, c) => ({ courses: t.courses + c.courses.length, required: t.required + c.courses.filter((x) => x.is_required).length }), { courses: 0, required: 0 })

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold text-slate-900">Competency Standards</h1>
          <p className="max-w-3xl text-sm text-slate-500">
            What each commodity requires. A chain level is required only when it has a <strong>required</strong> course — so a commodity
            ATI trains only at Production never shows the other levels as gaps. Optional courses are listed but never count as gaps.{' '}
            <Link to="/competency-framework" className="font-medium text-brand-700 underline">How the analysis works</Link>
          </p>
        </div>
        <Button onClick={() => setCommodityForm({})}>+ Commodity</Button>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <Input className="max-w-xs" placeholder="Search commodity or course…" value={search} onChange={(e) => setSearch(e.target.value)} />
        <p className="text-sm text-slate-500">
          {data.data.length} commodities · {totals.courses} courses · {totals.required} required
        </p>
      </div>
      {actionError && <ErrorBlock message={actionError} />}

      {commodities.map((c) => (
        <Card key={c.id}>
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3">
            <div>
              <h2 className="font-semibold text-slate-900">{c.name}</h2>
              <p className="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                Required chain levels:
                {c.required_chain_levels.length > 0
                  ? c.required_chain_levels.map((l) => <Badge key={l} tone="green">{l}</Badge>)
                  : <span className="text-slate-400">none yet</span>}
              </p>
            </div>
            <div className="flex flex-wrap gap-2">
              <Button size="sm" variant="secondary" onClick={() => setEditing({ commodity: c })}>+ Course</Button>
              <Button size="sm" variant="ghost" onClick={() => setCommodityForm({ commodity: c })}>✎ Edit</Button>
              {(() => {
                const used = c.courses.some((x) => x.batches > 0)
                return (
                  <Button
                    size="sm"
                    variant="ghost"
                    className={used ? 'text-slate-300' : 'text-red-600 hover:bg-red-50'}
                    disabled={used}
                    title={used ? 'Has training programs — can’t be deleted' : 'Delete this commodity and its courses'}
                    onClick={() => setDeleting({ kind: 'commodity', item: c })}
                  >
                    🗑 Delete
                  </Button>
                )
              })()}
            </div>
          </div>
          <div className="grid grid-cols-1 divide-y divide-slate-100 md:grid-cols-5 md:divide-x md:divide-y-0">
            {LEVELS.map((level) => {
              const courses = c.courses.filter((x) => x.chain_level === level)
              const required = courses.some((x) => x.is_required)
              return (
                <div key={level} className={clsx('min-h-24 p-3', !required && 'bg-slate-50/60')}>
                  <p className={clsx('text-xs font-semibold uppercase tracking-wide', required ? 'text-brand-700' : 'text-slate-400')}>
                    {level} {!required && <span className="font-normal normal-case">· not required</span>}
                  </p>
                  <ul className="mt-2 space-y-2">
                    {courses.map((course) => (
                      <li key={course.id} className="rounded-lg border border-slate-200 bg-white p-2 text-xs">
                        <button type="button" onClick={() => setEditing({ course, commodity: c })} className="text-left font-medium leading-snug text-slate-800 hover:text-brand-700">
                          {course.name}
                        </button>
                        <div className="mt-1.5 flex items-center justify-between gap-2">
                          <span className="flex items-center gap-1.5 text-slate-400">
                            {course.batches} batch{course.batches === 1 ? '' : 'es'}
                            <button type="button" onClick={() => setEditing({ course, commodity: c })} className="rounded px-1 text-slate-500 hover:bg-slate-100" title="Edit course" aria-label={`Edit ${course.name}`}>✎</button>
                            {course.batches === 0 && (
                              <button type="button" onClick={() => setDeleting({ kind: 'course', item: course })} className="rounded px-1 text-red-500 hover:bg-red-50" title="Delete course" aria-label={`Delete ${course.name}`}>🗑</button>
                            )}
                          </span>
                          <button
                            type="button"
                            onClick={() => toggle.mutate({ course, commodity: c })}
                            className={clsx('rounded-full px-2 py-0.5 font-semibold', course.is_required ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-500')}
                            title="Click to switch between required and optional"
                          >
                            {course.is_required ? 'Required' : 'Optional'}
                          </button>
                        </div>
                      </li>
                    ))}
                    {courses.length === 0 && <li className="text-xs text-slate-300">—</li>}
                  </ul>
                </div>
              )
            })}
          </div>
        </Card>
      ))}

      <CourseModal state={editing} onClose={() => setEditing(null)} onSaved={refresh} />
      <CommodityModal state={commodityForm} onClose={() => setCommodityForm(null)} onSaved={refresh} />

      <Modal open={deleting !== null} onClose={() => setDeleting(null)} title={deleting?.kind === 'commodity' ? 'Delete commodity?' : 'Delete course?'}>
        {deleting && (
          <>
            <p className="text-sm text-slate-600">
              {deleting.kind === 'commodity'
                ? <>This removes <strong>{deleting.item.name}</strong> and its {deleting.item.courses.length} course{deleting.item.courses.length === 1 ? '' : 's'} from the competency standards.</>
                : <>This removes the course <strong>{deleting.item.name}</strong> from the competency standards.</>}{' '}
              It can't be undone.
            </p>
            <div className="mt-5 flex justify-end gap-2">
              <Button variant="secondary" size="sm" onClick={() => setDeleting(null)}>Cancel</Button>
              <Button variant="danger" size="sm" onClick={() => remove.mutate(deleting)} disabled={remove.isPending}>
                {remove.isPending ? 'Deleting…' : 'Delete'}
              </Button>
            </div>
          </>
        )}
      </Modal>
    </div>
  )
}

function CourseModal({ state, onClose, onSaved }: { state: { course?: StandardCourse; commodity: StandardCommodity } | null; onClose: () => void; onSaved: () => void }) {
  const course = state?.course
  const [form, setForm] = useState<CoursePayload | null>(null)
  const [error, setError] = useState<string | null>(null)
  const key = state ? `${state.commodity.id}-${course?.id ?? 'new'}` : null
  const [loadedKey, setLoadedKey] = useState<string | null>(null)
  if (state && loadedKey !== key) {
    setLoadedKey(key)
    setError(null)
    setForm({ commodity_id: state.commodity.id, name: course?.name ?? '', chain_level: course?.chain_level ?? 'Production', is_required: course?.is_required ?? true })
  }

  const save = useMutation({
    mutationFn: () => (course ? competencyStandardsApi.updateCourse(course.id, form!) : competencyStandardsApi.addCourse(form!)),
    onSuccess: () => { onSaved(); onClose(); setLoadedKey(null) },
    onError: (e) => setError(extractErrorMessage(e)),
  })
  const remove = useMutation({
    mutationFn: () => competencyStandardsApi.removeCourse(course!.id),
    onSuccess: () => { onSaved(); onClose(); setLoadedKey(null) },
    onError: (e) => setError(extractErrorMessage(e)),
  })

  return (
    <Modal open={state !== null} onClose={() => { onClose(); setLoadedKey(null) }} title={course ? 'Edit course' : `Add a course to ${state?.commodity.name ?? ''}`}>
      {form && (
        <div className="space-y-4">
          {error && <ErrorBlock message={error} />}
          <Field label="Course name">
            <Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="e.g. Egg Handling and Grading" />
          </Field>
          <Field label="Chain level (one per course)">
            <Select value={form.chain_level} onChange={(e) => setForm({ ...form, chain_level: e.target.value as ChainLevel })}>
              {LEVELS.map((l) => <option key={l} value={l}>{l}</option>)}
            </Select>
          </Field>
          <label className="flex items-start gap-2 text-sm text-slate-700">
            <input type="checkbox" className="mt-0.5" checked={form.is_required} onChange={(e) => setForm({ ...form, is_required: e.target.checked })} />
            <span>
              <strong>Required</strong> for this commodity — trainees who train in {state?.commodity.name} and haven't attended it will show a gap.
            </span>
          </label>
          {course && course.batches > 0 && (
            <p className="text-xs text-slate-500">Changing the chain level also updates its {course.batches} existing batch{course.batches === 1 ? '' : 'es'}.</p>
          )}
          <div className="flex items-center justify-between gap-2 pt-2">
            {course && course.batches === 0 ? (
              <Button variant="ghost" className="text-red-600" onClick={() => remove.mutate()} disabled={remove.isPending}>Remove course</Button>
            ) : <span />}
            <Button onClick={() => save.mutate()} disabled={!form.name.trim() || save.isPending}>{save.isPending ? 'Saving…' : 'Save'}</Button>
          </div>
        </div>
      )}
    </Modal>
  )
}

function CommodityModal({ state, onClose, onSaved }: { state: { commodity?: StandardCommodity } | null; onClose: () => void; onSaved: () => void }) {
  const existing = state?.commodity
  const [name, setName] = useState('')
  const [description, setDescription] = useState('')
  const [error, setError] = useState<string | null>(null)
  const key = state ? existing?.id ?? 'new' : null
  const [loadedKey, setLoadedKey] = useState<number | string | null>(null)
  if (state && loadedKey !== key) {
    setLoadedKey(key)
    setName(existing?.name ?? '')
    setDescription(existing?.description ?? '')
    setError(null)
  }

  const save = useMutation({
    mutationFn: () => (existing
      ? competencyStandardsApi.updateCommodity(existing.id, { name, description: description || null })
      : competencyStandardsApi.addCommodity({ name, description: description || undefined })),
    onSuccess: () => { onSaved(); onClose(); setLoadedKey(null) },
    onError: (e) => setError(extractErrorMessage(e)),
  })
  return (
    <Modal open={state !== null} onClose={() => { onClose(); setLoadedKey(null) }} title={existing ? `Edit ${existing.name}` : 'Add a commodity'}>
      <div className="space-y-4">
        {error && <ErrorBlock message={error} />}
        <Field label="Commodity name"><Input value={name} onChange={(e) => setName(e.target.value)} placeholder="e.g. Tilapia" /></Field>
        <Field label="Description (optional)"><Input value={description} onChange={(e) => setDescription(e.target.value)} placeholder="Short note shown on the Competency Framework page" /></Field>
        {!existing && <p className="text-xs text-slate-500">Then add its courses and mark which are required.</p>}
        <Button className="w-full" onClick={() => save.mutate()} disabled={!name.trim() || save.isPending}>
          {save.isPending ? 'Saving…' : existing ? 'Save changes' : 'Add commodity'}
        </Button>
      </div>
    </Modal>
  )
}
