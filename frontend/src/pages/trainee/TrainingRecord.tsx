import { useEffect } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { documentsApi } from '../../api/documents'
import { extractErrorMessage } from '../../api/client'
import { Badge, Button, Card, CardHeader, ErrorBlock, LoadingBlock, ReviewStatusBadge } from '../../components/ui'
import { SessionList } from '../officer/ProgramMonitoring'

/**
 * Trainee: everything the system recorded for one training — the QR
 * check-in, the evaluation forms, the profile details behind the
 * Information Form, and the Re-Entry Plan. Opened from "My Documents".
 */
export default function TrainingRecord() {
  const historyId = Number(useParams().trainingHistoryId)
  const { hash } = useLocation()
  const { data, isLoading, error } = useQuery({
    queryKey: ['trainee', 'me', 'record', historyId],
    queryFn: () => documentsApi.myRecord(historyId),
  })

  // Jump to the section the trainee tapped (#attendance, #evaluation, #profile).
  useEffect(() => {
    if (data && hash) document.getElementById(hash.slice(1))?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }, [data, hash])

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error, 'Could not load this training record.')} />

  const formsDone = data.evaluation_forms.filter((f) => f.submitted).length
  const plan = data.re_entry_plan

  return (
    <div className="space-y-5">
      <div>
        <Link to="/trainee/documents" className="text-sm text-brand-700 hover:underline">← Back to My Documents</Link>
        <h1 className="mt-2 text-xl font-semibold text-slate-900">My training record</h1>
        <p className="text-sm text-slate-500">{data.training_program_name}</p>
        {data.digital_documents && <div className="mt-2"><Badge tone="green">All documents completed online</Badge></div>}
      </div>

      {data.progress && data.progress.status !== 'Not Tracked' && (
        <Card className={data.progress.status === 'Finished' ? 'border-green-200 bg-green-50' : 'border-amber-200 bg-amber-50'}>
          <div className="px-5 py-4 text-sm">
            <p className="font-semibold text-slate-900">
              {data.progress.status === 'Finished' ? '✓ You have finished this training — every requirement is met.' : 'Training not finished yet — still to do:'}
            </p>
            {data.progress.missing.length > 0 && <ul className="mt-1 list-disc space-y-0.5 pl-5 text-slate-700">{data.progress.missing.map((m) => <li key={m}>{m}</li>)}</ul>}
          </div>
        </Card>
      )}

      <Card id="attendance" className="scroll-mt-20">
        <CardHeader
          title="Attendance (QR check-in)"
          subtitle={data.attendance.tracked ? `${data.attendance.hours_attended} of ${data.attendance.hours_required} required hours · ${data.attendance.absences} absence(s)` : undefined}
          action={data.attendance.tracked ? <Badge tone={data.attendance.complete ? 'green' : 'amber'}>{data.attendance.complete ? 'Hours complete' : 'Hours incomplete'}</Badge> : <Badge tone="green">Recorded</Badge>}
        />
        {data.attendance.tracked && (
          <div className="border-b border-slate-100 px-5 py-3 text-sm">
            <p className="text-xs font-medium uppercase tracking-wide text-slate-500">Morning / afternoon sessions</p>
            <SessionList sessions={data.attendance.sessions} />
            {data.attendance.missing_time_out > 0 && <p className="mt-2 text-xs text-amber-700">Remember to scan the QR again when you leave — sessions without a time out don't count hours.</p>}
          </div>
        )}
        <dl className="grid gap-3 px-5 py-4 text-sm sm:grid-cols-2">
          <Item label="Date attended" value={data.attendance.date_attended} />
          <Item label="Checked in at" value={data.attendance.recorded_at ? new Date(data.attendance.recorded_at).toLocaleString() : null} />
          <Item label="How it was recorded" value={data.attendance.via_qr ? 'Scanned the training’s attendance QR code' : 'Recorded by the Project Officer'} />
          <Item label="Venue" value={data.attendance.venue} />
        </dl>
      </Card>

      <Card id="evaluation" className="scroll-mt-20">
        <CardHeader
          title="Evaluation forms"
          subtitle={data.evaluation_forms.length ? `${formsDone} of ${data.evaluation_forms.length} submitted` : 'This training has no evaluation forms.'}
        />
        <div className="divide-y divide-slate-100">
          {data.evaluation_forms.map((f) => (
            <div key={f.code} className="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
              <div>
                <p className="font-medium text-slate-800">{f.title}</p>
                <p className="text-xs text-slate-500">
                  {f.progress ? `${f.progress.done} of ${f.progress.total} resource persons evaluated` : f.submitted ? 'Submitted' : 'Not yet submitted'}
                </p>
              </div>
              <Link to={f.code === 'rp_evaluation' ? `/trainee/training-history/${historyId}/evaluation` : `/trainee/training-history/${historyId}/forms/${f.code}`}>
                <Button size="sm" variant={f.submitted ? 'secondary' : 'primary'}>{f.submitted ? '🔍 View my answers' : 'Fill in'}</Button>
              </Link>
            </div>
          ))}
        </div>
      </Card>

      <Card id="profile" className="scroll-mt-20">
        <CardHeader
          title="My details (Information Form)"
          subtitle="Taken from your trainee profile."
          action={data.profile_missing.length ? <Badge tone="amber">Incomplete</Badge> : <Badge tone="green">Complete</Badge>}
        />
        <dl className="grid gap-3 px-5 py-4 text-sm sm:grid-cols-2">
          {data.profile.map((p) => <Item key={p.field} label={p.label} value={p.value} />)}
        </dl>
        {data.profile_missing.length > 0 && (
          <p className="border-t border-slate-100 px-5 py-3 text-xs text-amber-700">
            Missing: {data.profile_missing.join(', ')}. Ask your Project Officer to update your profile.
          </p>
        )}
      </Card>

      <Card id="re-entry" className="scroll-mt-20">
        <CardHeader
          title="Re-Entry Plan"
          action={plan.submitted ? <ReviewStatusBadge submitted status={plan.review_status ?? 'pending'} /> : <Badge tone="slate">Not submitted</Badge>}
        />
        <div className="px-5 py-4">
          {plan.uploaded && !plan.answers ? (
            <p className="text-sm text-slate-600">Submitted as an uploaded file{plan.date_submitted ? ` on ${plan.date_submitted}` : ''}.</p>
          ) : (
            <Link to={`/trainee/training-history/${historyId}/re-entry-plan`}>
              <Button size="sm" variant={plan.answers ? 'secondary' : 'primary'}>{plan.answers ? '🔍 View my plan' : 'Fill in online'}</Button>
            </Link>
          )}
        </div>
      </Card>
    </div>
  )
}

function Item({ label, value }: { label: string; value: string | null | undefined }) {
  return (
    <div>
      <dt className="text-xs uppercase tracking-wide text-slate-400">{label}</dt>
      <dd className={value ? 'text-slate-800' : 'text-slate-400'}>{value || 'Not recorded'}</dd>
    </div>
  )
}
