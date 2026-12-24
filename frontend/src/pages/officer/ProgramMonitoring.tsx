import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useLocation, useParams } from 'react-router-dom'
import clsx from 'clsx'
import {
  formatDay,
  formatTime,
  monitoringApi,
  PERIOD_LABEL,
  type ParticipantProgress,
  type ProgramMonitoring as Monitoring,
  type SessionPeriod,
  type SessionRow,
} from '../../api/monitoring'
import { trainingProgramsApi } from '../../api/trainingPrograms'
import { traineesApi } from '../../api/trainees'
import { extractErrorMessage } from '../../api/client'
import { EvaluationResults } from '../../components/EvaluationForms'
import MasterList from '../../components/MasterList'
import { Badge, Button, Card, CardHeader, EmptyState, ErrorBlock, Input, LoadingBlock, Modal, Select } from '../../components/ui'

type Tab = 'participants' | 'attendance' | 'tests' | 'evaluations' | 'list'

const TABS: Array<{ key: Tab; label: string }> = [
  { key: 'participants', label: 'Participants & Status' },
  { key: 'attendance', label: 'Attendance (AM / PM)' },
  { key: 'tests', label: 'Pre-test / Post-test' },
  { key: 'evaluations', label: 'Evaluation Summary' },
  { key: 'list', label: 'Master List' },
]

/**
 * Monitoring one training: every participant's attendance (morning and
 * afternoon time in / time out, hours, absences), pre/post-test scores,
 * evaluations, documents and Finished / Incomplete status — plus who takes
 * part (add a trainee, select from the waiting list).
 */
export default function ProgramMonitoring() {
  const id = Number(useParams().id)
  const base = useLocation().pathname.startsWith('/admin') ? '/admin' : '/officer'
  const [tab, setTab] = useState<Tab>('participants')
  const [addOpen, setAddOpen] = useState(false)
  const [notice, setNotice] = useState<{ ok: boolean; text: string } | null>(null)
  const queryClient = useQueryClient()

  const { data, isLoading, error } = useQuery({ queryKey: ['monitoring', id], queryFn: () => monitoringApi.program(id) })
  const { data: program } = useQuery({ queryKey: ['training-programs', id], queryFn: () => trainingProgramsApi.get(id) })

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['monitoring', id] })
  const act = useMutation({
    mutationFn: (fn: () => Promise<{ message: string }>) => fn(),
    onSuccess: (r) => { setNotice({ ok: true, text: r.message }); refresh() },
    onError: (e) => setNotice({ ok: false, text: extractErrorMessage(e) }),
  })

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error, 'Could not load this training.')} />

  const p = data.program
  const s = data.summary
  const dates = [p.start_date, p.end_date].filter((d, i, a) => d && a.indexOf(d) === i).join(' – ')

  return (
    <div className="space-y-5">
      <Link to={`${base}/training-programs`} className="text-sm text-brand-700 hover:underline">← Training Programs</Link>
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="min-w-0">
          <h1 className="text-xl font-semibold text-slate-900">{p.name}</h1>
          <p className="text-sm text-slate-500">
            {dates}{p.venue ? ` · ${p.venue}` : ''}{p.tmis_code ? ` · TMIS ${p.tmis_code}` : ''} · {p.sessions.length} sessions × {p.hours_per_session} hrs
            · <span className="font-medium text-slate-700">{p.required_hours} hrs required</span>
          </p>
        </div>
        <Button onClick={() => { setNotice(null); setAddOpen(true) }}>+ Add participant</Button>
      </div>

      {notice && (
        <p className={clsx('rounded-lg px-4 py-2.5 text-sm', notice.ok ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-700')}>{notice.ok ? '✓ ' : ''}{notice.text}</p>
      )}

      <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        <Tile label="Participants" value={p.max_participants ? `${p.seats_taken} / ${p.max_participants}` : s.participants + s.registered_not_attended} hint={p.max_participants ? 'seats taken / limit' : `${s.participants} attended · ${s.registered_not_attended} registered`} />
        <Tile label="Finished" value={s.finished} tone="green" hint="met every requirement" />
        <Tile label="Incomplete" value={s.incomplete} tone="red" hint="see what's missing below" />
        <Tile label="Avg. hours" value={s.average_hours ?? '—'} hint={`of ${p.required_hours} required`} />
        <Tile label="Absences" value={s.total_absences} hint="sessions missed, all participants" />
        <Tile label="Pre → Post test" value={s.average_pre_test != null || s.average_post_test != null ? `${s.average_pre_test ?? '—'}% → ${s.average_post_test ?? '—'}%` : '—'} hint="average score" />
      </div>

      <div className="flex gap-1 overflow-x-auto border-b border-slate-200">
        {TABS.map((t) => (
          <button
            key={t.key}
            onClick={() => setTab(t.key)}
            className={clsx('whitespace-nowrap border-b-2 px-3 py-2 text-sm font-medium', tab === t.key ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-800')}
          >
            {t.label}
          </button>
        ))}
      </div>

      {tab === 'participants' && <ParticipantsTab data={data} base={base} onAct={(fn) => { setNotice(null); act.mutate(fn) }} busy={act.isPending} />}
      {tab === 'attendance' && (
        <AttendanceTab
          data={data}
          programId={id}
          onClose={(date, period) => { setNotice(null); act.mutate(() => monitoringApi.closeSession(id, date, period)) }}
          onSaved={(text) => { setNotice({ ok: true, text }); refresh() }}
          busy={act.isPending}
        />
      )}
      {tab === 'tests' && <TestsTab data={data} />}
      {tab === 'evaluations' && (program ? <Card><EvaluationResults program={program} onEdit={() => {}} /></Card> : <LoadingBlock />)}
      {tab === 'list' && (program ? <Card className="p-5"><MasterList program={program} /></Card> : <LoadingBlock />)}

      <AddParticipantModal
        open={addOpen}
        onClose={() => setAddOpen(false)}
        programId={id}
        full={p.max_participants != null && p.seats_taken >= p.max_participants}
        onAdded={(msg) => { setAddOpen(false); setNotice({ ok: true, text: msg }); refresh() }}
      />
    </div>
  )
}

function Tile({ label, value, hint, tone }: { label: string; value: React.ReactNode; hint?: string; tone?: 'green' | 'red' }) {
  return (
    <Card className="px-4 py-3">
      <p className="text-[11px] font-medium uppercase tracking-wide text-slate-500">{label}</p>
      <p className={clsx('mt-0.5 text-xl font-semibold tabular-nums', tone === 'green' ? 'text-green-700' : tone === 'red' ? 'text-red-600' : 'text-slate-900')}>{value}</p>
      {hint && <p className="text-[11px] text-slate-400">{hint}</p>}
    </Card>
  )
}

export function StatusBadge({ status }: { status: string }) {
  if (status === 'Finished' || status === 'Passed') return <Badge tone="green">{status}</Badge>
  if (status === 'Incomplete') return <Badge tone="red">{status}</Badge>
  return <Badge tone="slate">{status}</Badge>
}

function ParticipantsTab({ data, base, onAct, busy }: { data: Monitoring; base: string; onAct: (fn: () => Promise<{ message: string }>) => void; busy: boolean }) {
  const id = data.program.id
  const [open, setOpen] = useState<number | null>(null)

  return (
    <div className="space-y-5">
      <Card>
        <CardHeader
          title={`Attended (${data.participants.length})`}
          subtitle="Finished = required hours attended, pre/post-test taken, evaluations submitted and every document approved. Click a row to see what is missing."
        />
        {data.participants.length === 0 ? (
          <EmptyState title="No one has attended yet" description="Participants appear here after they scan the training's attendance QR." />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-2">Participant</th>
                  <th className="px-4 py-2">Hours</th>
                  <th className="hidden px-4 py-2 md:table-cell">Absences</th>
                  <th className="hidden px-4 py-2 md:table-cell">Pre / Post</th>
                  <th className="hidden px-4 py-2 lg:table-cell">Evaluations</th>
                  <th className="hidden px-4 py-2 lg:table-cell">Documents</th>
                  <th className="px-4 py-2">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data.participants.map((r) => (
                  <ParticipantRow key={r.training_history_id} r={r} base={base} open={open === r.training_history_id} onToggle={() => setOpen(open === r.training_history_id ? null : r.training_history_id)} />
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      {data.not_yet_attended.length > 0 && (
        <Card>
          <CardHeader
            title={`Registered, not yet attended (${data.not_yet_attended.length})`}
            subtitle={data.program.max_participants ? `Seats: ${data.program.seats_taken} of ${data.program.max_participants} taken. Select people from the waiting list when a seat is free.` : 'Selected participants can check in with the attendance QR.'}
          />
          <ul className="divide-y divide-slate-100">
            {data.not_yet_attended.map((r) => (
              <li key={r.registration_id} className="flex flex-col gap-2 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <Link to={`/officer/trainees/${r.trainee.id}`} className="font-medium text-slate-800 hover:underline">{r.trainee.name}</Link>
                  <p className="text-xs text-slate-500">
                    {[r.trainee.sex, r.trainee.city_municipality].filter(Boolean).join(' · ')}
                    {r.registered_at && ` · ${r.added_by_officer ? 'added by officer' : 'registered'} ${new Date(r.registered_at).toLocaleDateString()}`}
                  </p>
                </div>
                <div className="flex items-center gap-2">
                  {r.status === 'waitlisted' ? <Badge tone="amber">Waiting list</Badge> : <Badge tone="blue">Selected</Badge>}
                  {r.status === 'waitlisted' ? (
                    <Button size="sm" disabled={busy} onClick={() => onAct(() => monitoringApi.setParticipantStatus(id, r.registration_id, 'selected'))}>Select</Button>
                  ) : (
                    <Button size="sm" variant="secondary" disabled={busy} onClick={() => onAct(() => monitoringApi.setParticipantStatus(id, r.registration_id, 'waitlisted'))}>Move to waiting list</Button>
                  )}
                  <Button size="sm" variant="ghost" disabled={busy} onClick={() => window.confirm(`Remove ${r.trainee.name} from this training?`) && onAct(() => monitoringApi.removeParticipant(id, r.registration_id))}>Remove</Button>
                </div>
              </li>
            ))}
          </ul>
        </Card>
      )}
    </div>
  )
}

function ParticipantRow({ r, base, open, onToggle }: { r: ParticipantProgress; base: string; open: boolean; onToggle: () => void }) {
  const a = r.attendance
  const pre = r.tests.pre_test
  const post = r.tests.post_test
  const evalDone = r.evaluations.filter((e) => e.submitted).length
  return (
    <>
      <tr className="cursor-pointer hover:bg-slate-50" onClick={onToggle}>
        <td className="px-4 py-2.5">
          <Link to={`${base === '/admin' ? '/officer' : base}/trainees/${r.trainee.id}`} onClick={(e) => e.stopPropagation()} className="font-medium text-slate-800 hover:underline">{r.trainee.name}</Link>
          <p className="text-xs text-slate-400">{[r.trainee.sex, r.trainee.city_municipality].filter(Boolean).join(' · ')}</p>
        </td>
        <td className="px-4 py-2.5 tabular-nums">
          {a.tracked ? <span className={a.complete ? 'text-green-700' : 'text-red-600'}>{a.hours_attended} / {a.hours_required}</span> : <span className="text-xs text-slate-400" title={a.note ?? ''}>Not tracked</span>}
        </td>
        <td className="hidden px-4 py-2.5 tabular-nums md:table-cell">{a.tracked ? a.absences : '—'}{a.missing_time_out > 0 && <span className="ml-1 text-xs text-amber-600">({a.missing_time_out} no time-out)</span>}</td>
        {r.imported ? (
          <>
            <td className="hidden px-4 py-2.5 text-xs text-slate-400 md:table-cell">paper record</td>
            <td className="hidden px-4 py-2.5 text-slate-400 lg:table-cell">—</td>
            <td className="hidden px-4 py-2.5 text-slate-400 lg:table-cell">—</td>
          </>
        ) : (
          <>
            <td className="hidden px-4 py-2.5 tabular-nums md:table-cell">
              {pre.taken ? `${pre.percentage}%` : pre.published ? <span className="text-red-500">—</span> : 'n/a'} / {post.taken ? `${post.percentage}%` : post.published ? <span className="text-red-500">—</span> : 'n/a'}
            </td>
            <td className="hidden px-4 py-2.5 lg:table-cell">{evalDone} / {r.evaluations.length}</td>
            <td className="hidden px-4 py-2.5 lg:table-cell">{r.documents.approved} / {r.documents.total} approved</td>
          </>
        )}
        <td className="px-4 py-2.5"><StatusBadge status={r.status} /></td>
      </tr>
      {open && (
        <tr className="bg-slate-50/60">
          <td colSpan={7} className="px-4 pb-4 pt-1">
            <div className="grid grid-cols-1 gap-4 text-sm md:grid-cols-2">
              <div>
                <p className="font-medium text-slate-700">{r.status === 'Finished' ? 'Every requirement is met.' : r.status === 'Incomplete' ? 'Still missing:' : 'Imported record — requirements were tracked on paper.'}</p>
                {r.missing.length > 0 && <ul className="mt-1 list-disc space-y-0.5 pl-5 text-red-700">{r.missing.map((m) => <li key={m}>{m}</li>)}</ul>}
                <p className="mt-3 font-medium text-slate-700">Documents</p>
                <ul className="mt-1 space-y-0.5">
                  {r.documents.items.map((d) => (
                    <li key={d.code} className="flex justify-between gap-2"><span className="text-slate-600">{d.name}</span><DocStatus status={d.submitted || d.review_status !== 'pending' ? d.review_status : 'missing'} /></li>
                  ))}
                </ul>
              </div>
              <div>
                <p className="font-medium text-slate-700">Sessions</p>
                {a.tracked ? <SessionList sessions={a.sessions} /> : <p className="mt-1 text-slate-500">{a.note}</p>}
              </div>
            </div>
          </td>
        </tr>
      )}
    </>
  )
}

export function DocStatus({ status }: { status: string }) {
  const map: Record<string, [string, string]> = {
    approved: ['Approved', 'text-green-700'],
    pending: ['For review', 'text-amber-600'],
    needs_revision: ['Needs revision', 'text-red-600'],
    rejected: ['Rejected', 'text-red-600'],
    missing: ['Not submitted', 'text-slate-400'],
  }
  const [label, cls] = map[status] ?? [status, 'text-slate-500']
  return <span className={clsx('text-xs font-medium', cls)}>{label}</span>
}

export function SessionList({ sessions }: { sessions: SessionRow[] }) {
  return (
    <ul className="mt-1 space-y-0.5">
      {sessions.map((s) => (
        <li key={s.date + s.period} className="flex justify-between gap-2">
          <span className="text-slate-600">{formatDay(s.date)} · {PERIOD_LABEL[s.period]}</span>
          <span className="tabular-nums"><SessionCell s={s} /></span>
        </li>
      ))}
    </ul>
  )
}

function SessionCell({ s }: { s: SessionRow }) {
  if (s.status === 'absent') return <span className="text-xs font-medium text-red-600">Absent</span>
  if (s.status === 'upcoming') return <span className="text-xs text-slate-400">Upcoming</span>
  return (
    <span className={clsx('text-xs', s.status === 'no_time_out' ? 'text-amber-700' : 'text-slate-700')}>
      {formatTime(s.time_in)} – {s.time_out ? formatTime(s.time_out) : s.status === 'in' ? 'in session' : 'no time-out'}
      {s.hours != null && <span className="ml-1 text-slate-400">({s.hours}h)</span>}
      {s.source === 'officer' && <span className="ml-1 rounded bg-sky-50 px-1 text-[10px] font-medium text-sky-700" title="Recorded by hand by the Project Officer">by officer</span>}
    </span>
  )
}

function AttendanceTab({ data, programId, onClose, onSaved, busy }: {
  data: Monitoring
  programId: number
  onClose: (date: string, period: 'am' | 'pm') => void
  onSaved: (message: string) => void
  busy: boolean
}) {
  const [marking, setMarking] = useState<MarkDraft | null>(null)
  const tracked = data.participants.filter((p) => p.attendance.tracked)
  const columns = Array.from(new Map(tracked.flatMap((p) => p.attendance.sessions).map((s) => [s.date + s.period, { date: s.date, period: s.period }])).values())
    .sort((a, b) => (a.date + a.period).localeCompare(b.date + b.period))
  const sessionCols = columns.length ? columns : data.program.sessions

  return (
    <Card>
      <CardHeader
        title="Attendance per session"
        subtitle="Participants scan the attendance QR when they arrive (time in) and again when they leave (time out), morning and afternoon. Hours = time in to time out (with a 15-minute grace), up to the session length. For someone who cannot scan (no phone or no account), use Mark present — or click an Absent cell."
        action={<Button size="sm" className="whitespace-nowrap" onClick={() => setMarking({})}>Mark present</Button>}
      />
      {tracked.length === 0 ? (
        <EmptyState title="No session attendance yet" description="Show the Attendance QR at the venue; each scan records a time in or time out for the current morning or afternoon session." />
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 uppercase text-slate-500">
              <tr>
                <th className="sticky left-0 bg-slate-50 px-3 py-2">Participant</th>
                {sessionCols.map((c) => (
                  <th key={c.date + c.period} className="whitespace-nowrap px-3 py-2 text-center">
                    {formatDay(c.date)}<br />{PERIOD_LABEL[c.period]}
                    <button
                      className="mt-1 block w-full rounded border border-slate-200 bg-white px-1 py-0.5 text-[10px] font-medium normal-case text-slate-600 hover:bg-slate-100 disabled:opacity-50"
                      disabled={busy}
                      title="Give everyone still timed in a time out at the end of this session"
                      onClick={() => window.confirm(`Close the ${PERIOD_LABEL[c.period].toLowerCase()} session of ${formatDay(c.date)}? Everyone without a time out gets one now (or at the session's end).`) && onClose(c.date, c.period)}
                    >
                      Close session
                    </button>
                  </th>
                ))}
                <th className="px-3 py-2 text-right">Hours</th>
                <th className="px-3 py-2 text-right">Absent</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {tracked.map((p) => {
                const byKey = new Map(p.attendance.sessions.map((s) => [s.date + s.period, s]))
                return (
                  <tr key={p.training_history_id}>
                    <td className="sticky left-0 whitespace-nowrap bg-white px-3 py-2 font-medium text-slate-800">{p.trainee.name}</td>
                    {sessionCols.map((c) => {
                      const s = byKey.get(c.date + c.period)
                      return <td key={c.date + c.period} className="whitespace-nowrap px-3 py-2 text-center">{s && canMark(s) ? (
                        <button
                          type="button"
                          className="rounded px-1 py-0.5 hover:bg-sky-50 hover:ring-1 hover:ring-sky-200"
                          title={s.source === 'officer' ? 'Edit or remove this hand-recorded session' : 'Mark present for this session'}
                          onClick={() => setMarking({ traineeId: p.trainee.id, date: s.date, period: s.period, session: s })}
                        >
                          <SessionCell s={s} />
                        </button>
                      ) : s ? <SessionCell s={s} /> : '—'}</td>
                    })}
                    <td className={clsx('px-3 py-2 text-right font-medium tabular-nums', p.attendance.complete ? 'text-green-700' : 'text-red-600')}>{p.attendance.hours_attended} / {p.attendance.hours_required}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{p.attendance.absences}</td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
      )}
      {data.participants.length > tracked.length && (
        <p className="border-t border-slate-100 px-5 py-2.5 text-xs text-slate-500">
          {data.participants.length - tracked.length} participant(s) have no session log (imported paper records, or a single check-in from before morning/afternoon tracking) and are counted as attended.
        </p>
      )}
      <AttendanceModal data={data} programId={programId} draft={marking} onClose={() => setMarking(null)} onSaved={onSaved} />
    </Card>
  )
}

const canMark = (s: SessionRow) => s.source === 'officer' || s.status === 'absent'

/** Today's date in the Philippines, YYYY-MM-DD. */
const manilaToday = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila' }).format(new Date())
/** "HH:MM" in Philippine time from an ISO timestamp. */
const manilaHm = (iso: string | null | undefined) =>
  iso ? new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Manila', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date(iso)) : ''
const DEFAULT_TIMES: Record<SessionPeriod, [string, string]> = { am: ['08:00', '12:00'], pm: ['13:00', '17:00'] }

type MarkDraft = { traineeId?: number; date?: string; period?: SessionPeriod; session?: SessionRow }

function AttendanceModal({ data, programId, draft, onClose, onSaved }: {
  data: Monitoring
  programId: number
  draft: MarkDraft | null
  onClose: () => void
  onSaved: (message: string) => void
}) {
  const today = manilaToday()
  // Everyone who may be marked: participants with an attendance record (not imported) and selected registrants who have not attended yet.
  const people = [
    ...data.participants.filter((p) => !p.imported).map((p) => ({ id: p.trainee.id, name: p.trainee.name ?? '—' })),
    ...data.not_yet_attended.filter((r) => r.status === 'selected').map((r) => ({ id: r.trainee.id, name: `${r.trainee.name ?? '—'} (not yet attended)` })),
  ].sort((a, b) => a.name.localeCompare(b.name))
  const sessions = data.program.sessions.filter((s) => s.date <= today)
  const current = [...sessions].reverse()[0]

  const [traineeId, setTraineeId] = useState<number | ''>('')
  const [session, setSession] = useState('')
  const [timeIn, setTimeIn] = useState('')
  const [timeOut, setTimeOut] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [opened, setOpened] = useState<MarkDraft | null>(null)

  // Fill the form each time it opens.
  if (draft && draft !== opened) {
    setOpened(draft)
    const date = draft.date ?? current?.date ?? ''
    const period = draft.period ?? current?.period ?? 'am'
    setTraineeId(draft.traineeId ?? '')
    setSession(date ? `${date}|${period}` : '')
    const officer = draft.session?.source === 'officer'
    setTimeIn(officer ? manilaHm(draft.session?.time_in) : DEFAULT_TIMES[period][0])
    setTimeOut(officer ? manilaHm(draft.session?.time_out) : DEFAULT_TIMES[period][1])
    setError(null)
  }

  const [date, period] = session.split('|') as [string, SessionPeriod]
  const existingLog = draft?.session?.source === 'officer' && draft.session.date === date && draft.session.period === period && draft.traineeId === traineeId ? draft.session.log_id : null

  const save = useMutation({
    mutationFn: () => monitoringApi.recordAttendance(programId, { trainee_id: Number(traineeId), date, period, time_in: timeIn, time_out: timeOut || null }),
    onSuccess: (r) => { onSaved(r.message); onClose() },
    onError: (e) => setError(extractErrorMessage(e, 'Could not record the attendance.')),
  })
  const remove = useMutation({
    mutationFn: () => monitoringApi.removeAttendance(programId, Number(existingLog)),
    onSuccess: (r) => { onSaved(r.message); onClose() },
    onError: (e) => setError(extractErrorMessage(e, 'Could not remove this session.')),
  })

  return (
    <Modal open={!!draft} onClose={onClose} title="Mark present">
      <form
        className="space-y-3"
        onSubmit={(e) => { e.preventDefault(); setError(null); save.mutate() }}
      >
        <p className="text-sm text-slate-600">
          For a participant who cannot scan the attendance QR (no phone or no account). The session is labelled <span className="rounded bg-sky-50 px-1 text-xs font-medium text-sky-700">by officer</span> so it can be told apart from QR scans.
        </p>
        <label className="block text-sm">
          <span className="mb-1 block font-medium text-slate-700">Participant</span>
          <Select value={traineeId} onChange={(e) => setTraineeId(e.target.value ? Number(e.target.value) : '')} required>
            <option value="">Choose a participant…</option>
            {people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
          </Select>
        </label>
        <label className="block text-sm">
          <span className="mb-1 block font-medium text-slate-700">Session</span>
          <Select
            value={session}
            required
            onChange={(e) => {
              setSession(e.target.value)
              const p = e.target.value.split('|')[1] as SessionPeriod
              if (p) { setTimeIn(DEFAULT_TIMES[p][0]); setTimeOut(DEFAULT_TIMES[p][1]) }
            }}
          >
            <option value="">Choose the session…</option>
            {sessions.map((s) => <option key={s.date + s.period} value={`${s.date}|${s.period}`}>{formatDay(s.date)} — {PERIOD_LABEL[s.period]}</option>)}
          </Select>
          {sessions.length === 0 && <span className="mt-1 block text-xs text-amber-700">The training has not started yet.</span>}
        </label>
        <div className="grid grid-cols-2 gap-3">
          <label className="block text-sm">
            <span className="mb-1 block font-medium text-slate-700">Time in</span>
            <Input type="time" value={timeIn} onChange={(e) => setTimeIn(e.target.value)} required />
          </label>
          <label className="block text-sm">
            <span className="mb-1 block font-medium text-slate-700">Time out <span className="font-normal text-slate-400">(optional)</span></span>
            <Input type="time" value={timeOut} onChange={(e) => setTimeOut(e.target.value)} />
          </label>
        </div>
        <p className="text-xs text-slate-500">Leave the time out blank if they are still in the session; “Close session” gives it later.</p>
        {error && <ErrorBlock message={error} />}
        <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
          {existingLog ? (
            <button type="button" className="text-sm text-red-600 hover:underline disabled:opacity-50" disabled={remove.isPending}
              onClick={() => window.confirm('Remove this hand-recorded session? The participant will show as absent for it.') && remove.mutate()}>
              Remove this session
            </button>
          ) : <span />}
          <div className="flex gap-2">
            <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
            <Button type="submit" disabled={save.isPending || !traineeId || !session}>{save.isPending ? 'Saving…' : 'Save attendance'}</Button>
          </div>
        </div>
      </form>
    </Modal>
  )
}

function TestsTab({ data }: { data: Monitoring }) {
  const rows = data.participants.filter((p) => !p.imported)
  const anyPublished = rows.some((p) => p.tests.pre_test.published || p.tests.post_test.published)
  return (
    <Card>
      <CardHeader title="Pre-test and post-test per participant" subtitle="Scores of the online tests; the gain shows how much each participant improved after the training." />
      {!anyPublished ? (
        <EmptyState title="No published tests" description="Create and publish the Pre-test and Post-test from Training Programs → Tests." />
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 text-xs uppercase text-slate-500">
              <tr><th className="px-4 py-2">Participant</th><th className="px-4 py-2">Pre-test</th><th className="px-4 py-2">Post-test</th><th className="px-4 py-2">Gain</th></tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {rows.map((p) => (
                <tr key={p.training_history_id}>
                  <td className="px-4 py-2 font-medium text-slate-800">{p.trainee.name}</td>
                  <td className="px-4 py-2 tabular-nums"><Score t={p.tests.pre_test} /></td>
                  <td className="px-4 py-2 tabular-nums"><Score t={p.tests.post_test} /></td>
                  <td className={clsx('px-4 py-2 font-medium tabular-nums', (p.test_gain ?? 0) > 0 ? 'text-green-700' : (p.test_gain ?? 0) < 0 ? 'text-red-600' : 'text-slate-500')}>
                    {p.test_gain != null ? `${p.test_gain > 0 ? '+' : ''}${p.test_gain} pts` : '—'}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Card>
  )
}

function Score({ t }: { t: ParticipantProgress['tests']['pre_test'] }) {
  if (!t.published) return <span className="text-slate-400">n/a</span>
  if (!t.taken) return <span className="text-red-600">Not taken</span>
  return (
    <span>
      {t.score}/{t.max_score} <span className="text-slate-500">({t.percentage}%)</span>{' '}
      {t.passed != null && <Badge tone={t.passed ? 'green' : 'red'}>{t.passed ? 'Passed' : 'Failed'}</Badge>}
    </span>
  )
}

function AddParticipantModal({ open, onClose, programId, full, onAdded }: { open: boolean; onClose: () => void; programId: number; full: boolean; onAdded: (msg: string) => void }) {
  const [q, setQ] = useState('')
  const [error, setError] = useState<string | null>(null)
  const { data, isFetching } = useQuery({
    queryKey: ['trainees', 'picker', q],
    queryFn: () => traineesApi.list({ q, per_page: 8 }),
    enabled: open && q.trim().length >= 2,
  })
  const add = useMutation({
    mutationFn: (traineeId: number) => monitoringApi.addParticipant(programId, traineeId),
    onSuccess: (r) => { setQ(''); setError(null); onAdded(r.message) },
    onError: (e) => setError(extractErrorMessage(e, 'Could not add this trainee.')),
  })

  return (
    <Modal open={open} onClose={onClose} title="Add a participant">
      <div className="space-y-3">
        <p className="text-sm text-slate-600">Search for a trainee and add them to this training. They can then check in with the attendance QR.</p>
        {full && <p className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">This training has reached its participant limit. Raise the limit (Edit training) or remove someone first.</p>}
        <Input autoFocus placeholder="Type at least 2 letters of the name…" value={q} onChange={(e) => setQ(e.target.value)} />
        {error && <ErrorBlock message={error} />}
        {isFetching && <p className="text-xs text-slate-400">Searching…</p>}
        <ul className="divide-y divide-slate-100">
          {(data?.data ?? []).map((t) => (
            <li key={t.id} className="flex items-center justify-between gap-2 py-2">
              <div>
                <p className="text-sm font-medium text-slate-800">{t.full_name}</p>
                <p className="text-xs text-slate-500">{[t.sex, t.city_municipality, t.province].filter(Boolean).join(' · ')}</p>
              </div>
              <Button size="sm" disabled={add.isPending} onClick={() => add.mutate(t.id)}>Add</Button>
            </li>
          ))}
        </ul>
        {q.trim().length >= 2 && !isFetching && (data?.data.length ?? 0) === 0 && <p className="text-sm text-slate-500">No trainee found. Create their profile first under Trainees.</p>}
      </div>
    </Modal>
  )
}
