import { Fragment, useEffect, useRef, useState } from 'react'
import clsx from 'clsx'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useLocation } from 'react-router-dom'
import { trainingProgramsApi, type TrainingProgramPayload } from '../../api/trainingPrograms'
import { trainingProgramTestsApi } from '../../api/tests'
import { attendanceApi } from '../../api/attendance'
import { metaApi } from '../../api/meta'
import RegistrationQrPanel from '../../components/RegistrationQrPanel'
import MasterList from '../../components/MasterList'
import ResourcePersonsEditor from '../../components/ResourcePersonsEditor'
import { EvaluationChecklist, EvaluationResults } from '../../components/EvaluationForms'
import PosterPicker from '../../components/PosterPicker'
import { competencyStandardsApi } from '../../api/competencyStandards'
import { extractErrorMessage } from '../../api/client'
import type { TestQuestion, TestType, TrainingProgram } from '../../types'
import { Badge, Button, Card, ErrorBlock, Field, Input, LoadingBlock, Modal, Pagination, Select, Textarea } from '../../components/ui'

const emptyForm: TrainingProgramPayload = {
  name: '',
  tmis_code: '',
  description: '',
  resource_person_name: '',
  resource_persons: [''],
  topics: [],
  // A typical training: the RP and the Overall evaluation. The officer adjusts the checklist.
  required_evaluations: ['rp_evaluation', 'overall_evaluation'],
  digital_documents: false,
  chain_levels: ['Production'],
  venue: '',
  max_participants: null,
  hours_per_session: 4,
  required_hours: null,
  start_date: '',
  end_date: '',
  status: 'upcoming',
  is_posted: false,
}

/** Days from start to end date (inclusive), for the required-hours hint. */
function dayCount(start: string, end?: string | null): number {
  if (!start) return 0
  const a = new Date(start + 'T00:00:00').getTime()
  const b = end ? new Date(end + 'T00:00:00').getTime() : a
  return Math.max(1, Math.round((Math.max(a, b) - a) / 86400000) + 1)
}

const statusTone: Record<string, 'slate' | 'green' | 'amber' | 'blue'> = {
  upcoming: 'blue',
  ongoing: 'amber',
  completed: 'green',
  cancelled: 'slate',
}

export default function TrainingPrograms() {
  const base = useLocation().pathname.startsWith('/admin') ? '/admin' : '/officer'
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [statusTab, setStatusTab] = useState<string>('all')
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [commodityId, setCommodityId] = useState('')
  const [chainLevel, setChainLevel] = useState('')
  useEffect(() => {
    const t = window.setTimeout(() => { setDebouncedSearch(search.trim()); setPage(1) }, 300)
    return () => window.clearTimeout(t)
  }, [search])
  const { data: standards } = useQuery({ queryKey: ['competency-standards'], queryFn: competencyStandardsApi.list })
  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<TrainingProgram | null>(null)
  const [form, setForm] = useState<TrainingProgramPayload>(emptyForm)
  const [error, setError] = useState<string | null>(null)
  const [testsProgram, setTestsProgram] = useState<TrainingProgram | null>(null)
  const [registrantsProgram, setRegistrantsProgram] = useState<TrainingProgram | null>(null)
  const [qrProgram, setQrProgram] = useState<TrainingProgram | null>(null)
  const [shareProgram, setShareProgram] = useState<TrainingProgram | null>(null)
  const [evalProgram, setEvalProgram] = useState<TrainingProgram | null>(null)

  const { data: meta } = useQuery({ queryKey: ['meta'], queryFn: metaApi.get })
  const { data, isLoading } = useQuery({
    queryKey: ['training-programs', page, statusTab, debouncedSearch, commodityId, chainLevel],
    queryFn: () =>
      trainingProgramsApi.list({
        page,
        q: debouncedSearch || undefined,
        commodity_id: commodityId || undefined,
        chain_level: chainLevel || undefined,
        status: ['upcoming', 'ongoing', 'completed', 'cancelled'].includes(statusTab) ? statusTab : undefined,
        has_participants: statusTab === 'has_participants',
      }),
    placeholderData: (prev) => prev,
  })

  const [posterFile, setPosterFile] = useState<File | null>(null)
  const [posterRemoved, setPosterRemoved] = useState(false)

  // Save the training, then its poster (a new training only has an id after the first call).
  const saveMutation = useMutation({
    mutationFn: async (payload: TrainingProgramPayload) => {
      const saved = editing ? await trainingProgramsApi.update(editing.id, payload) : await trainingProgramsApi.create(payload)
      if (posterFile) await trainingProgramsApi.uploadPoster(saved.id, posterFile)
      else if (posterRemoved && editing?.poster_url) await trainingProgramsApi.removePoster(saved.id)
      return saved
    },
    onSuccess: () => { queryClient.invalidateQueries({ queryKey: ['training-programs'] }); close() },
    onError: (err) => {
      queryClient.invalidateQueries({ queryKey: ['training-programs'] })
      setError(extractErrorMessage(err))
    },
  })
  const deleteMutation = useMutation({
    mutationFn: (id: number) => trainingProgramsApi.remove(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['training-programs'] }),
  })

  function openCreate() {
    setEditing(null)
    setForm(emptyForm)
    setPosterFile(null)
    setPosterRemoved(false)
    setError(null)
    setModalOpen(true)
  }

  function openEdit(p: TrainingProgram) {
    setEditing(p)
    setPosterFile(null)
    setPosterRemoved(false)
    setForm({
      name: p.name,
      tmis_code: p.tmis_code ?? '',
      description: p.description ?? '',
      resource_person_name: p.resource_person_name ?? '',
      resource_persons: p.resource_persons?.length ? p.resource_persons : [''],
      topics: p.topics ?? [],
      required_evaluations: p.required_evaluations ?? ['rp_evaluation'],
      digital_documents: !!p.digital_documents,
      chain_levels: p.chain_levels.slice(0, 1),
      training_course_id: p.training_course_id ?? null,
      venue: p.venue ?? '',
      max_participants: p.max_participants ?? null,
      hours_per_session: p.hours_per_session ?? 4,
      required_hours: p.required_hours ?? null,
      start_date: p.start_date,
      end_date: p.end_date ?? '',
      status: p.status,
      is_posted: p.is_posted,
    })
    setError(null)
    setModalOpen(true)
  }

  function close() {
    setModalOpen(false)
  }

  /** Registration QR / Edit / More — in the last column on wide screens, under the name on phones. */
  function programActions(p: TrainingProgram) {
    return (
      <>
        <Link to={`${base}/training-programs/${p.id}`} className="inline-flex items-center rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-brand-700">Monitor</Link>
        <Button size="sm" variant="secondary" onClick={() => setShareProgram(p)}>Registration QR</Button>
        <Button size="sm" variant="secondary" onClick={() => openEdit(p)}>Edit</Button>
        <MoreMenu
          items={[
            { label: 'Attendance QR', onClick: () => setQrProgram(p) },
            { label: 'Pre-/Post-Tests', onClick: () => setTestsProgram(p) },
            { label: 'Evaluation forms', onClick: () => setEvalProgram(p) },
            { label: 'Master list', onClick: () => setRegistrantsProgram(p) },
            { label: 'Delete', danger: true, onClick: () => { if (confirm(`Delete "${p.name}"?`)) deleteMutation.mutate(p.id) } },
          ]}
        />
      </>
    )
  }

  function handleSubmit() {
    setError(null)
    const resource_persons = (form.resource_persons ?? []).map((n) => n.trim()).filter(Boolean)
    // The list is the source of truth; the server rebuilds the printable "A; B; C" text from it.
    const { resource_person_name: _legacy, ...rest } = form
    void _legacy
    const payload = { ...rest, resource_persons, topics: (form.topics ?? []).filter((t) => t.name.trim() !== '') }
    saveMutation.mutate(payload)
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold text-slate-900">Training Programs</h1>
          <p className="text-sm text-slate-500">Manage training programs by chain level, schedule, and status.</p>
        </div>
        <Button onClick={openCreate}>+ New Training Program</Button>
      </div>

      <div className="space-y-3">
        <div className="flex flex-wrap gap-2" role="tablist" aria-label="Filter by status">
          {[
            ['all', 'All'],
            ['ongoing', 'Happening now'],
            ['upcoming', 'Upcoming'],
            ['has_participants', 'Has participants'],
            ['completed', 'Completed'],
            ['cancelled', 'Cancelled'],
          ].map(([key, label]) => {
            const count = data?.status_counts?.[key]
            return (
              <button
                key={key}
                role="tab"
                aria-selected={statusTab === key}
                onClick={() => { setStatusTab(key); setPage(1) }}
                className={clsx(
                  'rounded-full px-3 py-1.5 text-xs font-medium transition',
                  statusTab === key ? 'bg-brand-600 text-white' : 'border border-slate-300 bg-white text-slate-600 hover:bg-slate-50',
                )}
              >
                {label}{count !== undefined && <span className={clsx('ml-1.5', statusTab === key ? 'text-brand-100' : 'text-slate-400')}>{count}</span>}
              </button>
            )
          })}
        </div>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <Input placeholder="Search training name…" value={search} onChange={(e) => setSearch(e.target.value)} />
          <Select value={commodityId} onChange={(e) => { setCommodityId(e.target.value); setPage(1) }} aria-label="Commodity">
            <option value="">All commodities</option>
            {standards?.data.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </Select>
          <Select value={chainLevel} onChange={(e) => { setChainLevel(e.target.value); setPage(1) }} aria-label="Chain level">
            <option value="">All chain levels</option>
            {(meta?.chain_levels ?? ['Production', 'Post-Harvest', 'Processing', 'Marketing', 'Consumption']).map((l) => <option key={l} value={l}>{l}</option>)}
          </Select>
        </div>
      </div>

      <Card>
        {isLoading && <LoadingBlock />}
        {data && (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                  <tr>
                    <th className="px-3 py-2.5 sm:px-5 md:min-w-[18rem]">Training</th>
                    <th className="hidden px-4 py-2.5 md:table-cell">Chain Level</th>
                    <th className="hidden px-4 py-2.5 md:table-cell">Dates</th>
                    <th className="hidden px-4 py-2.5 text-right lg:table-cell">Attendees</th>
                    <th className="hidden px-4 py-2.5 text-right md:table-cell">Registrants</th>
                    <th className="hidden px-4 py-2.5 md:table-cell" />
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {data.data.map((p, i) => {
                    const active = isActive(p)
                    const prevActive = i > 0 && isActive(data.data[i - 1])
                    return (
                      <Fragment key={p.id}>
                        {i === 0 && active && <GroupRow label="Active & joined trainings" />}
                        {!active && (i === 0 || prevActive) && <GroupRow label="Past & other trainings" />}
                        <tr className={active ? 'bg-brand-50/50' : undefined}>
                          <td className={clsx('px-3 py-3 sm:px-5', active && 'border-l-4 border-brand-500')}>
                            <div className="flex items-start gap-3 md:items-center">
                              {p.poster_url ? (
                                <img src={p.poster_url} alt="" className="h-14 w-11 shrink-0 rounded-md border border-slate-200 object-cover" loading="lazy" />
                              ) : (
                                <div className="flex h-14 w-11 shrink-0 items-center justify-center rounded-md border border-dashed border-slate-200 text-slate-300" aria-hidden>🖼️</div>
                              )}
                              <div className="min-w-0">
                                <Link to={`${base}/training-programs/${p.id}`} className="font-medium leading-snug text-slate-800 hover:text-brand-700 hover:underline">{p.name}</Link>
                                <div className="mt-1 flex flex-wrap gap-1.5">
                                  {p.status === 'ongoing' && <Badge tone="amber">Happening now</Badge>}
                                  {p.status === 'upcoming' && <Badge tone="blue">Upcoming</Badge>}
                                  {(p.status === 'completed' || p.status === 'cancelled') && <Badge tone={statusTone[p.status]}>{p.status}</Badge>}
                                  {(p.registration_count ?? 0) > 0 && <Badge tone="green">{p.registration_count} joined</Badge>}
                                  {p.is_posted && <Badge tone="slate">Posted</Badge>}
                                  {!p.tmis_code && p.status !== 'cancelled' && <Badge tone="amber">TMIS code needed</Badge>}
                                  {p.digital_documents && <Badge tone="green">Digital documents</Badge>}
                                  {p.max_participants ? <Badge tone="slate">Limit {p.max_participants}</Badge> : null}
                                </div>
                                {/* Phones: the hidden columns and the actions, under the name. */}
                                <p className="mt-1.5 text-xs text-slate-500 md:hidden">
                                  {p.chain_levels.join(', ')} · {p.start_date}{p.end_date && p.end_date !== p.start_date ? ` to ${p.end_date}` : ''} ·{' '}
                                  <button className="underline decoration-dotted" onClick={() => setRegistrantsProgram(p)}>{p.registration_count ?? 0} registrant{(p.registration_count ?? 0) === 1 ? '' : 's'}</button>
                                </p>
                                <div className="mt-2 flex flex-wrap items-center gap-1.5 md:hidden">
                                  {programActions(p)}
                                </div>
                              </div>
                            </div>
                          </td>
                          <td className="hidden px-4 py-3 text-slate-600 md:table-cell">{p.chain_levels.join(', ')}</td>
                          <td className="hidden whitespace-nowrap px-4 py-3 text-slate-600 md:table-cell">
                            {p.start_date}
                            {p.end_date && p.end_date !== p.start_date && <span className="block text-xs text-slate-400">to {p.end_date}</span>}
                          </td>
                          <td className="hidden px-4 py-3 text-right tabular-nums text-slate-600 lg:table-cell">{p.attendee_count ?? 0}</td>
                          <td className="hidden px-4 py-3 text-right tabular-nums md:table-cell">
                            <button className="text-slate-700 underline decoration-dotted hover:text-brand-700" onClick={() => setRegistrantsProgram(p)} title="Open master list">
                              {p.registration_count ?? 0}
                            </button>
                          </td>
                          <td className="hidden px-4 py-3 md:table-cell">
                            <div className="flex items-center justify-end gap-1.5 whitespace-nowrap">
                              {programActions(p)}
                            </div>
                          </td>
                        </tr>
                      </Fragment>
                    )
                  })}
                  {data.data.length === 0 && (
                    <tr><td colSpan={6} className="px-5 py-10 text-center text-sm text-slate-400">{statusTab !== 'all' || debouncedSearch || commodityId || chainLevel ? 'No trainings match these filters.' : 'No training programs yet.'}</td></tr>
                  )}
                </tbody>
              </table>
            </div>
            <Pagination page={data.meta.current_page} lastPage={data.meta.last_page} onChange={setPage} />
          </>
        )}
      </Card>

      <Modal open={modalOpen} onClose={close} title={editing ? 'Edit Training Program' : 'New Training Program'}>
        <div className="space-y-4">
          {error && <ErrorBlock message={error} />}
          <Field label="Program Name">
            <Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
          </Field>
          <Field label="TMIS Code">
            <Input
              value={form.tmis_code ?? ''}
              onChange={(e) => setForm({ ...form, tmis_code: e.target.value.trim() })}
              placeholder="e.g. ATI-13-CDMS-CO2ky"
              maxLength={60}
            />
            <p className="mt-1 text-xs text-slate-500">
              Paste the code from TMIS. It is printed on the certificates, and participants get their certificate only once it is set.
            </p>
          </Field>
          <Field label="Poster (optional)">
            <PosterPicker
              currentUrl={editing?.poster_url}
              file={posterFile}
              removed={posterRemoved}
              onPick={(f) => { setPosterFile(f); setPosterRemoved(false) }}
              onRemove={() => { setPosterFile(null); setPosterRemoved(true) }}
            />
          </Field>
          <Field label="Description">
            <Textarea rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
          </Field>
          <Field label="Resource Persons & their topics">
            <ResourcePersonsEditor
              names={form.resource_persons ?? []}
              topics={form.topics ?? []}
              onChange={(resource_persons, topics) => setForm({ ...form, resource_persons, topics })}
            />
          </Field>
          <Field label="Evaluation forms participants must fill">
            <EvaluationChecklist
              value={form.required_evaluations ?? []}
              onChange={(required_evaluations) => setForm({ ...form, required_evaluations })}
            />
          </Field>
          <label className="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 px-3 py-3 hover:bg-slate-50">
            <input
              type="checkbox"
              className="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
              checked={!!form.digital_documents}
              onChange={(e) => setForm({ ...form, digital_documents: e.target.checked })}
            />
            <span>
              <span className="block text-sm font-medium text-slate-800">Digital documents only</span>
              <span className="block text-xs text-slate-500">
                Participants complete every document in the app and can't upload files: attendance by QR, pre-/post-tests and
                evaluation forms online, the Information Form from their profile, and the Re-Entry Plan as an online form.
              </span>
            </span>
          </label>
          <CourseFields
            key={editing?.id ?? `new-${modalOpen}`}
            courseId={form.training_course_id ?? null}
            chainLevel={form.chain_levels[0] ?? 'Production'}
            chainLevels={meta?.chain_levels ?? ['Production', 'Post-Harvest', 'Processing', 'Marketing', 'Consumption']}
            onChange={(courseId, level) => setForm({ ...form, training_course_id: courseId, chain_levels: [level] })}
          />
          <div className="grid grid-cols-2 gap-4">
            <Field label="Status">
              <Select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>
                {(meta?.training_statuses ?? ['upcoming', 'ongoing', 'completed', 'cancelled']).map((s) => (
                  <option key={s} value={s}>{s}</option>
                ))}
              </Select>
            </Field>
          </div>
          <Field label="Venue">
            <Input value={form.venue} onChange={(e) => setForm({ ...form, venue: e.target.value })} />
          </Field>
          <div className="grid grid-cols-2 gap-4">
            <Field label="Start Date">
              <Input type="date" value={form.start_date} onChange={(e) => setForm({ ...form, start_date: e.target.value })} required />
            </Field>
            <Field label="End Date">
              <Input type="date" value={form.end_date} onChange={(e) => setForm({ ...form, end_date: e.target.value })} />
            </Field>
          </div>
          <div className="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-3">
            <p className="text-xs text-slate-500">
              Attendance is taken per session — morning and afternoon of every training day. Participants scan the Attendance QR on arrival (time in) and when leaving (time out).
            </p>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
              <Field label="Participant limit">
                <Input type="number" min={1} placeholder="No limit" value={form.max_participants ?? ''} onChange={(e) => setForm({ ...form, max_participants: e.target.value ? Number(e.target.value) : null })} />
              </Field>
              <Field label="Hours per session">
                <Input type="number" min={0.5} max={8} step={0.5} value={form.hours_per_session ?? 4} onChange={(e) => setForm({ ...form, hours_per_session: Number(e.target.value) || 4 })} />
              </Field>
              <Field label="Required hours">
                <Input
                  type="number"
                  min={0.5}
                  step={0.5}
                  placeholder={`${dayCount(form.start_date, form.end_date) * 2 * (form.hours_per_session ?? 4)} (all sessions)`}
                  value={form.required_hours ?? ''}
                  onChange={(e) => setForm({ ...form, required_hours: e.target.value ? Number(e.target.value) : null })}
                />
              </Field>
            </div>
            <p className="text-xs text-slate-500">
              {dayCount(form.start_date, form.end_date)} day(s) × 2 sessions × {form.hours_per_session ?? 4} hrs = {dayCount(form.start_date, form.end_date) * 2 * (form.hours_per_session ?? 4)} scheduled hours.
              Leave "Required hours" empty to require all of them. With a limit, people who join after it is reached go to a waiting list you can select from.
            </p>
          </div>
          <label className="flex cursor-pointer items-center gap-2 text-sm text-slate-700">
            <input
              type="checkbox"
              checked={form.is_posted ?? false}
              onChange={(e) => setForm({ ...form, is_posted: e.target.checked })}
              className="h-3.5 w-3.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
            />
            Open for trainee registration
          </label>
          <Button
            className="w-full"
            onClick={handleSubmit}
            disabled={!form.name || !form.start_date || form.chain_levels.length === 0 || saveMutation.isPending}
          >
            {saveMutation.isPending ? (posterFile ? 'Saving & uploading poster…' : 'Saving…') : editing ? 'Save Changes' : 'Create Training Program'}
          </Button>
        </div>
      </Modal>

      <Modal
        open={testsProgram !== null}
        onClose={() => setTestsProgram(null)}
        title={testsProgram ? `Tests — ${testsProgram.name}` : 'Tests'}
        wide
      >
        {testsProgram && <TestsManager trainingProgramId={testsProgram.id} />}
      </Modal>

      <Modal
        open={evalProgram !== null}
        onClose={() => setEvalProgram(null)}
        title={evalProgram ? `Evaluation Forms — ${evalProgram.name}` : 'Evaluation Forms'}
        wide
      >
        {evalProgram && <EvaluationResults program={evalProgram} onEdit={() => { const p = evalProgram; setEvalProgram(null); openEdit(p) }} />}
      </Modal>

      <Modal
        open={registrantsProgram !== null}
        onClose={() => setRegistrantsProgram(null)}
        title={registrantsProgram ? `Master List — ${registrantsProgram.name}` : 'Master List'}
        wide
      >
        {registrantsProgram && <MasterList program={registrantsProgram} />}
      </Modal>

      <Modal
        open={qrProgram !== null}
        onClose={() => setQrProgram(null)}
        title={qrProgram ? `Attendance QR — ${qrProgram.name}` : 'Attendance QR'}
      >
        {qrProgram && <AttendanceQrPanel trainingProgramId={qrProgram.id} />}
      </Modal>

      <Modal
        open={shareProgram !== null}
        onClose={() => {
          if (shareProgram) queryClient.invalidateQueries({ queryKey: ['training-programs'] })
          setShareProgram(null)
        }}
        title={shareProgram ? `Registration QR — ${shareProgram.name}` : 'Registration QR'}
      >
        {shareProgram && <RegistrationQrPanel program={shareProgram} />}
      </Modal>
    </div>
  )
}

/**
 * Commodity → course picker. The course (from the Competency Standards)
 * decides the training's single chain level; without a course the officer
 * picks exactly one level.
 */
function CourseFields({
  courseId,
  chainLevel,
  chainLevels,
  onChange,
}: {
  courseId: number | null
  chainLevel: string
  chainLevels: string[]
  onChange: (courseId: number | null, chainLevel: string) => void
}) {
  const { data } = useQuery({ queryKey: ['competency-standards'], queryFn: competencyStandardsApi.list })
  const commodities = data?.data ?? []
  const currentCommodity = commodities.find((c) => c.courses.some((x) => x.id === courseId))
  const [commodityId, setCommodityId] = useState<number | null>(null)
  const shownCommodityId = commodityId ?? currentCommodity?.id ?? null
  const commodity = commodities.find((c) => c.id === shownCommodityId)
  const course = commodity?.courses.find((x) => x.id === courseId)

  return (
    <div className="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-3">
      <p className="text-xs text-slate-500">
        Link the training to its course so trainees' competency gaps count it.{' '}
        <a href="/competency-framework" target="_blank" rel="noreferrer" className="font-medium text-brand-700 underline">Why?</a>
      </p>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <Field label="Commodity">
          <Select
            value={shownCommodityId ?? ''}
            onChange={(e) => { setCommodityId(e.target.value ? Number(e.target.value) : null); onChange(null, chainLevel) }}
          >
            <option value="">— Not linked —</option>
            {commodities.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </Select>
        </Field>
        <Field label="Course">
          <Select
            value={courseId ?? ''}
            disabled={!commodity}
            onChange={(e) => {
              const picked = commodity?.courses.find((x) => x.id === Number(e.target.value))
              onChange(picked ? picked.id : null, picked ? picked.chain_level : chainLevel)
            }}
          >
            <option value="">{commodity ? 'Choose the course…' : 'Choose a commodity first'}</option>
            {chainLevels.map((level) => {
              const courses = commodity?.courses.filter((x) => x.chain_level === level) ?? []
              return courses.length > 0 ? (
                <optgroup key={level} label={level}>
                  {courses.map((x) => <option key={x.id} value={x.id}>{x.name}{x.is_required ? '' : ' (optional)'}</option>)}
                </optgroup>
              ) : null
            })}
          </Select>
        </Field>
      </div>
      <Field label="Chain level">
        {course ? (
          <p className="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700">
            <strong>{course.chain_level}</strong> <span className="text-slate-400">— set by the course ({course.is_required ? 'required' : 'optional'} for {commodity?.name})</span>
          </p>
        ) : (
          <Select value={chainLevel} onChange={(e) => onChange(null, e.target.value)}>
            {chainLevels.map((l) => <option key={l} value={l}>{l}</option>)}
          </Select>
        )}
      </Field>
    </div>
  )
}

/** Ongoing/upcoming, or already has people on its master list — what officers act on. */
function isActive(p: TrainingProgram) {
  return p.status === 'ongoing' || p.status === 'upcoming' || (p.registration_count ?? 0) > 0
}

/** Small "More ▾" dropdown so secondary row actions don't stack the row tall. */
function MoreMenu({ items }: { items: Array<{ label: string; onClick: () => void; danger?: boolean }> }) {
  const [open, setOpen] = useState(false)
  const ref = useRef<HTMLDivElement>(null)

  useEffect(() => {
    if (!open) return
    const close = (e: MouseEvent) => { if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false) }
    document.addEventListener('mousedown', close)
    return () => document.removeEventListener('mousedown', close)
  }, [open])

  return (
    <div className="relative" ref={ref}>
      <Button size="sm" variant="secondary" onClick={() => setOpen((o) => !o)} aria-haspopup="menu" aria-expanded={open}>
        More ▾
      </Button>
      {open && (
        <div role="menu" className="absolute right-0 z-30 mt-1 w-44 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
          {items.map((it) => (
            <button
              key={it.label}
              role="menuitem"
              onClick={() => { setOpen(false); it.onClick() }}
              className={clsx('block w-full px-3 py-2 text-left text-sm hover:bg-slate-50', it.danger ? 'text-red-600' : 'text-slate-700')}
            >
              {it.label}
            </button>
          ))}
        </div>
      )}
    </div>
  )
}

function GroupRow({ label }: { label: string }) {
  return (
    <tr className="bg-slate-50">
      <td colSpan={6} className="px-5 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</td>
    </tr>
  )
}

function AttendanceQrPanel({ trainingProgramId }: { trainingProgramId: number }) {
  const { data, isLoading, error } = useQuery({
    queryKey: ['training-programs', trainingProgramId, 'attendance-qr'],
    queryFn: () => attendanceApi.generateQr(trainingProgramId),
  })

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error, 'Could not generate a QR code.')} />

  return (
    <div className="flex flex-col items-center gap-3 text-center">
      <img src={data.qr_data_uri} alt="Attendance QR code" className="h-56 w-56" />
      <p className="text-sm text-slate-600">
        Trainees scan this with their phone camera — no app needed. The <strong>first scan</strong> in the morning or afternoon records their <strong>time in</strong>; scanning <strong>again when leaving</strong> records their <strong>time out</strong>.
      </p>
      <p className="text-xs text-slate-500">Morning = before 12:00 noon, afternoon = from 12:00. A morning still open at lunch is closed by the next scan before 1:00 PM.</p>
      <p className="text-xs text-slate-400">Expires {new Date(data.expires_at).toLocaleString()}</p>
    </div>
  )
}

const emptyQuestion = (): TestQuestion => ({ type: 'multiple_choice', question_text: '', options: ['', ''], correct_answer: '', points: 1 })

function TestsManager({ trainingProgramId }: { trainingProgramId: number }) {
  const [activeType, setActiveType] = useState<TestType>('pre_test')

  return (
    <div>
      <div className="mb-4 flex gap-2 border-b border-slate-200">
        {(['pre_test', 'post_test'] as const).map((t) => (
          <button
            key={t}
            onClick={() => setActiveType(t)}
            className={`border-b-2 px-3 py-2 text-sm font-medium ${
              activeType === t ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-700'
            }`}
          >
            {t === 'pre_test' ? 'Pre-Test' : 'Post-Test'}
          </button>
        ))}
      </div>
      <TestEditor key={activeType} trainingProgramId={trainingProgramId} type={activeType} />
    </div>
  )
}

function TestEditor({ trainingProgramId, type }: { trainingProgramId: number; type: TestType }) {
  const queryClient = useQueryClient()
  const { data, isLoading } = useQuery({
    queryKey: ['training-programs', trainingProgramId, 'tests', type],
    queryFn: () => trainingProgramTestsApi.show(trainingProgramId, type),
  })

  const [title, setTitle] = useState('')
  const [instructions, setInstructions] = useState('')
  const [passingScore, setPassingScore] = useState(70)
  const [questions, setQuestions] = useState<TestQuestion[]>([emptyQuestion()])
  // Which option *index* is marked correct, per question (keyed by the
  // question's position in `questions`) — not the option's text. Two
  // options can share identical wording (especially placeholder text while
  // still drafting), and deriving "which one is correct" from a text
  // lookup always resolves to the first match, so clicking the 2nd or 3rd
  // identical-text option would visually snap the check mark back to the
  // 1st. This tracks the actual clicked position directly instead.
  const [correctIndex, setCorrectIndex] = useState<Record<number, number>>({})
  const [error, setError] = useState<string | null>(null)
  const [saved, setSaved] = useState(false)

  useEffect(() => {
    if (data?.exists && data.test) {
      setTitle(data.test.title)
      setInstructions(data.test.instructions ?? '')
      setPassingScore(data.test.passing_score)
      const loaded = data.test.questions.length > 0 ? data.test.questions : [emptyQuestion()]
      setQuestions(loaded)
      // Best-effort on load: the saved data is text-only, so this can only
      // guess the first matching option — correct once the officer clicks
      // a specific one again.
      setCorrectIndex(
        Object.fromEntries(loaded.map((q, i) => [i, (q.options ?? []).indexOf(q.correct_answer ?? '')])),
      )
    } else if (data && !data.exists) {
      setTitle('')
      setInstructions('')
      setPassingScore(70)
      setQuestions([emptyQuestion()])
      setCorrectIndex({})
    }
  }, [data])

  const saveMutation = useMutation({
    mutationFn: () => trainingProgramTestsApi.upsert(trainingProgramId, type, { title, instructions, passing_score: passingScore, questions }),
    onSuccess: () => {
      setError(null)
      setSaved(true)
      setTimeout(() => setSaved(false), 2000)
      queryClient.invalidateQueries({ queryKey: ['training-programs', trainingProgramId, 'tests', type] })
    },
    onError: (err) => setError(extractErrorMessage(err)),
  })

  const removeMutation = useMutation({
    mutationFn: () => trainingProgramTestsApi.remove(trainingProgramId, type),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['training-programs', trainingProgramId, 'tests', type] }),
  })

  const publishMutation = useMutation({
    // Save whatever's currently in the form first, so Publish can never make
    // live a stale version from before the officer's last unsaved edits.
    mutationFn: async () => {
      await trainingProgramTestsApi.upsert(trainingProgramId, type, { title, instructions, passing_score: passingScore, questions })
      return trainingProgramTestsApi.publish(trainingProgramId, type)
    },
    onSuccess: () => {
      setError(null)
      queryClient.invalidateQueries({ queryKey: ['training-programs', trainingProgramId, 'tests', type] })
    },
    onError: (err) => setError(extractErrorMessage(err)),
  })

  const unpublishMutation = useMutation({
    mutationFn: () => trainingProgramTestsApi.unpublish(trainingProgramId, type),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['training-programs', trainingProgramId, 'tests', type] }),
  })

  // Its own call (not part of Save) so switching it on after trainees took the test never touches the questions.
  const reviewMutation = useMutation({
    mutationFn: (allow: boolean) => trainingProgramTestsApi.setReview(trainingProgramId, type, allow),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['training-programs', trainingProgramId, 'tests', type] }),
    onError: (err) => setError(extractErrorMessage(err)),
  })

  function updateQuestion(i: number, patch: Partial<TestQuestion>) {
    setQuestions((qs) => qs.map((q, idx) => (idx === i ? { ...q, ...patch } : q)))
  }

  function updateOption(qi: number, oi: number, value: string) {
    setQuestions((qs) =>
      qs.map((q, idx) => (idx === qi ? { ...q, options: (q.options ?? []).map((o, j) => (j === oi ? value : o)) } : q)),
    )
  }

  if (isLoading) return <LoadingBlock />

  const isValid = title.trim() !== '' && questions.every((q) => q.question_text.trim() !== '' && (q.correct_answer ?? '').trim() !== '')

  return (
    <div className="space-y-4">
      {error && <ErrorBlock message={error} />}
      {data?.exists && (
        <div className="flex items-center gap-2">
          <Badge tone={data.test?.is_published ? 'green' : 'amber'}>{data.test?.is_published ? 'Published' : 'Draft'}</Badge>
          <span className="text-xs text-slate-500">
            {data.test?.is_published
              ? "Trainees can see and take this test right now."
              : "Trainees won't see this until you publish it."}
          </span>
        </div>
      )}
      {data?.exists && data.test && (
        <label className="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3">
          <input
            type="checkbox"
            className="mt-0.5 h-4 w-4 accent-brand-600"
            checked={data.test.allow_review ?? false}
            disabled={reviewMutation.isPending}
            onChange={(e) => reviewMutation.mutate(e.target.checked)}
          />
          <span className="text-sm">
            <span className="font-medium text-slate-900">Let trainees review their answers</span>
            <span className="block text-xs text-slate-500">
              After submitting, trainees see each question with their answer and the correct one. Each test can still only be taken once.
              {type === 'pre_test' && (
                <span className="mt-1 block text-amber-700">
                  Tip: if the post-test uses the same questions, keep this off until trainees have taken the post-test.
                </span>
              )}
            </span>
          </span>
        </label>
      )}
      <Field label="Test Title">
        <Input value={title} onChange={(e) => setTitle(e.target.value)} placeholder="e.g. Production Basics Pre-Test" />
      </Field>
      <Field label="Instructions (optional)">
        <Textarea rows={2} value={instructions} onChange={(e) => setInstructions(e.target.value)} />
      </Field>
      <Field label="Passing Score (%)">
        <Input
          type="number"
          min={0}
          max={100}
          value={passingScore}
          onChange={(e) => setPassingScore(Number(e.target.value))}
          className="w-28"
        />
      </Field>

      <div className="space-y-3">
        <p className="text-sm font-medium text-slate-700">Questions</p>
        {questions.map((q, i) => (
          <Card key={i} className="p-4">
            <div className="flex items-start justify-between gap-3">
              <div className="flex-1 space-y-3">
                <div className="flex gap-3">
                  <Select
                    className="w-48"
                    value={q.type}
                    onChange={(e) =>
                      updateQuestion(i, {
                        type: e.target.value as TestQuestion['type'],
                        options: e.target.value === 'multiple_choice' ? ['', ''] : null,
                        correct_answer: '',
                      })
                    }
                  >
                    <option value="multiple_choice">Multiple Choice</option>
                    <option value="fill_blank">Fill in the Blank</option>
                    <option value="identification">Identification</option>
                  </Select>
                  <Input
                    type="number"
                    min={1}
                    value={q.points}
                    onChange={(e) => updateQuestion(i, { points: Number(e.target.value) })}
                    className="w-20"
                    title="Points"
                  />
                </div>
                <Textarea
                  rows={2}
                  placeholder="Question text"
                  value={q.question_text}
                  onChange={(e) => updateQuestion(i, { question_text: e.target.value })}
                />
                {q.type === 'multiple_choice' ? (
                  <div className="space-y-2">
                    {(q.options ?? []).map((opt, oi) => (
                      <div key={oi} className="flex items-center gap-2">
                        <input
                          type="radio"
                          name={`correct-${i}`}
                          checked={opt !== '' && correctIndex[i] === oi}
                          onChange={() => {
                            setCorrectIndex((c) => ({ ...c, [i]: oi }))
                            updateQuestion(i, { correct_answer: opt })
                          }}
                          title="Mark as correct answer"
                        />
                        <Input
                          value={opt}
                          onChange={(e) => {
                            updateOption(i, oi, e.target.value)
                            if (correctIndex[i] === oi) updateQuestion(i, { correct_answer: e.target.value })
                          }}
                          placeholder={`Option ${oi + 1}`}
                          className="flex-1"
                        />
                        {(q.options?.length ?? 0) > 2 && (
                          <button
                            type="button"
                            className="text-xs text-red-600"
                            onClick={() => {
                              updateQuestion(i, { options: (q.options ?? []).filter((_, j) => j !== oi) })
                              setCorrectIndex((c) => {
                                const current = c[i]
                                if (current === undefined) return c
                                if (current === oi) return { ...c, [i]: -1 } // the removed option was the correct one
                                return current > oi ? { ...c, [i]: current - 1 } : c
                              })
                            }}
                          >
                            Remove
                          </button>
                        )}
                      </div>
                    ))}
                    <Button size="sm" variant="ghost" onClick={() => updateQuestion(i, { options: [...(q.options ?? []), ''] })}>
                      + Add Option
                    </Button>
                    <p className="text-xs text-slate-400">Select the radio button next to the correct option.</p>
                  </div>
                ) : (
                  <Field label="Correct Answer">
                    <Input value={q.correct_answer} onChange={(e) => updateQuestion(i, { correct_answer: e.target.value })} />
                  </Field>
                )}
              </div>
              <button
                type="button"
                className="text-xs text-red-600 disabled:text-slate-300"
                disabled={questions.length <= 1}
                onClick={() => {
                  setQuestions((qs) => qs.filter((_, idx) => idx !== i))
                  setCorrectIndex((c) => {
                    const next: Record<number, number> = {}
                    Object.entries(c).forEach(([key, value]) => {
                      const idx = Number(key)
                      if (idx < i) next[idx] = value
                      else if (idx > i) next[idx - 1] = value
                      // idx === i (the removed question) is dropped
                    })
                    return next
                  })
                }}
              >
                Remove question
              </button>
            </div>
          </Card>
        ))}
        <Button size="sm" variant="secondary" onClick={() => setQuestions((qs) => [...qs, emptyQuestion()])}>
          + Add Question
        </Button>
      </div>

      <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-4">
        <div className="flex items-center gap-2">
          <Button onClick={() => saveMutation.mutate()} disabled={!isValid || saveMutation.isPending}>
            {saveMutation.isPending ? 'Saving…' : 'Save Draft'}
          </Button>
          {saved && <Badge tone="green">Saved</Badge>}
          {data?.exists &&
            (data.test?.is_published ? (
              <Button variant="secondary" size="sm" onClick={() => unpublishMutation.mutate()} disabled={unpublishMutation.isPending}>
                {unpublishMutation.isPending ? 'Unpublishing…' : 'Unpublish'}
              </Button>
            ) : (
              <Button variant="secondary" size="sm" onClick={() => publishMutation.mutate()} disabled={!isValid || publishMutation.isPending}>
                {publishMutation.isPending ? 'Publishing…' : 'Publish'}
              </Button>
            ))}
        </div>
        {data?.exists && (
          <Button
            variant="danger"
            size="sm"
            onClick={() => {
              if (confirm('Remove this test? Trainees will no longer be able to take it — the document will fall back to a plain upload.')) {
                removeMutation.mutate()
              }
            }}
          >
            Remove Test
          </Button>
        )}
      </div>
      <p className="text-xs text-slate-400">
        Save Draft keeps changes private to you. Publish is a separate step that makes the test visible and takeable by trainees —
        unsaved question edits are saved automatically before publishing.
      </p>
    </div>
  )
}
