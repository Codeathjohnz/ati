import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useSearchParams } from 'react-router-dom'
import clsx from 'clsx'
import { trainingRegistrationsApi, type UpcomingTraining as Training } from '../../api/trainingRegistrations'
import { extractErrorMessage } from '../../api/client'
import { Badge, Button, ErrorBlock, LoadingBlock, Modal } from '../../components/ui'

type UpcomingFilter = 'all' | 'ongoing' | 'upcoming' | 'joined' | 'not_joined'

const FILTERS: Array<{ key: UpcomingFilter; label: string; test: (t: Training) => boolean }> = [
  { key: 'all', label: 'All', test: () => true },
  { key: 'ongoing', label: 'Happening now', test: (t) => t.status === 'ongoing' },
  { key: 'upcoming', label: 'Upcoming', test: (t) => t.status === 'upcoming' },
  { key: 'joined', label: 'Joined', test: (t) => t.is_registered },
  { key: 'not_joined', label: 'Not joined yet', test: (t) => !t.is_registered },
]

function formatRange(start: string | null, end: string | null) {
  if (!start) return 'Date to be announced'
  const fmt = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })
  return end && end !== start ? `${fmt(start)} – ${fmt(end)}` : fmt(start)
}

/**
 * Every upcoming and ongoing training from every Project Officer — not only
 * the one whose QR code the trainee signed up through. One tap to join puts
 * them on the training's master list (what the officer prints for the RP).
 */
export default function UpcomingTraining() {
  const queryClient = useQueryClient()
  const [searchParams] = useSearchParams()
  const highlightId = Number(searchParams.get('program')) || null
  const [error, setError] = useState<string | null>(null)
  const [withdrawing, setWithdrawing] = useState<Training | null>(null)
  const [filter, setFilter] = useState<UpcomingFilter>('all')
  const [posterOf, setPosterOf] = useState<Training | null>(null)

  const { data, isLoading } = useQuery({ queryKey: ['trainee', 'me', 'upcoming-trainings'], queryFn: trainingRegistrationsApi.upcoming })

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['trainee', 'me', 'upcoming-trainings'] })
    queryClient.invalidateQueries({ queryKey: ['trainee', 'me', 'confirmations'] })
  }

  const join = useMutation({
    mutationFn: trainingRegistrationsApi.register,
    onSuccess: () => { setError(null); refresh() },
    onError: (err) => setError(extractErrorMessage(err, 'Could not join this training.')),
  })

  const withdraw = useMutation({
    mutationFn: trainingRegistrationsApi.withdraw,
    onSuccess: () => { setWithdrawing(null); refresh() },
    onError: (err) => setError(extractErrorMessage(err, 'Could not withdraw.')),
  })

  if (isLoading) return <LoadingBlock />

  const trainings = (data ?? []).filter((t) => FILTERS.find((f) => f.key === filter)!.test(t))

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-xl font-semibold text-slate-900">Upcoming Trainings</h1>
        <p className="text-sm text-slate-500">
          Trainings from all ATI-Caraga Project Officers. Tap <strong>Join</strong> to be added to the participant list — no need to register again.
        </p>
      </div>

      <div className="flex flex-wrap gap-2" role="tablist" aria-label="Filter trainings">
        {FILTERS.map((f) => (
          <button
            key={f.key}
            role="tab"
            aria-selected={filter === f.key}
            onClick={() => setFilter(f.key)}
            className={clsx(
              'rounded-full px-3 py-1.5 text-xs font-medium transition',
              filter === f.key ? 'bg-brand-600 text-white' : 'border border-slate-300 bg-white text-slate-600 hover:bg-slate-50',
            )}
          >
            {f.label} <span className={filter === f.key ? 'text-brand-100' : 'text-slate-400'}>{(data ?? []).filter(f.test).length}</span>
          </button>
        ))}
      </div>

      {error && <ErrorBlock message={error} />}

      <div className="grid items-start gap-4 lg:grid-cols-2">
        {trainings.map((t) => (
          <div
            key={t.id}
            className={clsx(
              'flex flex-col overflow-hidden rounded-2xl border bg-white shadow-sm',
              t.is_registered ? 'border-brand-200' : 'border-slate-200',
              highlightId === t.id && 'ring-2 ring-brand-500',
            )}
          >
            {t.poster_url && (
              <button
                type="button"
                onClick={() => setPosterOf(t)}
                className="group relative block h-56 w-full overflow-hidden bg-slate-100"
                aria-label={`View poster for ${t.name}`}
              >
                <img src={t.poster_url} alt="" loading="lazy" className="h-full w-full object-cover object-top transition duration-300 group-hover:scale-[1.02]" />
                <span className="absolute bottom-2 right-2 rounded-full bg-black/55 px-2.5 py-1 text-[11px] font-medium text-white">View poster</span>
              </button>
            )}
            <div className="flex flex-1 flex-col p-5">
            <div className="flex items-start justify-between gap-3">
              <h2 className="font-semibold leading-snug text-slate-900">{t.name}</h2>
              <Badge tone={t.status === 'ongoing' ? 'amber' : 'blue'} className="shrink-0">{t.status === 'ongoing' ? 'Happening now' : 'Upcoming'}</Badge>
            </div>

            <dl className="mb-4 mt-3 space-y-1.5 text-sm text-slate-600">
              <Row label="When">{formatRange(t.start_date, t.end_date)}</Row>
              <Row label="Where">{t.venue ?? 'Venue to be announced'}</Row>
              {t.chain_levels.length > 0 && <Row label="Focus">{t.chain_levels.join(', ')}</Row>}
              {t.resource_person_name && <Row label="Speaker">{t.resource_person_name}</Row>}
              {t.organizer && <Row label="Officer">{t.organizer}</Row>}
            </dl>

            <div className="mt-auto flex items-center justify-between gap-3 border-t border-slate-100 pt-4">
              <span className="text-xs text-slate-400">
                {t.registration_count ?? 0} {t.registration_count === 1 ? 'participant' : 'participants'}
              </span>
              {t.is_registered ? (
                <div className="flex items-center gap-2">
                  <Badge tone="green">✓ Joined</Badge>
                  <Button size="sm" variant="ghost" onClick={() => setWithdrawing(t)}>Withdraw</Button>
                </div>
              ) : (
                <Button onClick={() => join.mutate(t.id)} disabled={join.isPending && join.variables === t.id}>
                  {join.isPending && join.variables === t.id ? 'Joining…' : 'Join training'}
                </Button>
              )}
            </div>
            </div>
          </div>
        ))}
      </div>

      {trainings.length === 0 && (
        <div className="rounded-2xl border border-dashed border-slate-300 bg-white px-5 py-12 text-center text-sm text-slate-400">
          {filter === 'joined'
            ? "You haven't joined any upcoming training yet."
            : filter === 'all'
              ? 'No upcoming trainings right now. You will be notified when one opens.'
              : 'No trainings match this filter.'}
        </div>
      )}

      <Modal open={posterOf !== null} onClose={() => setPosterOf(null)} title={posterOf?.name ?? 'Poster'} wide>
        {posterOf?.poster_url && (
          <div className="space-y-4">
            <img src={posterOf.poster_url} alt={`Poster for ${posterOf.name}`} className="mx-auto max-h-[70vh] w-auto rounded-lg" />
            {!posterOf.is_registered && (
              <Button className="w-full" onClick={() => { join.mutate(posterOf.id); setPosterOf(null) }}>Join this training</Button>
            )}
          </div>
        )}
      </Modal>

      <Modal open={withdrawing !== null} onClose={() => setWithdrawing(null)} title="Withdraw from this training?">
        {withdrawing && (
          <>
            <p className="text-sm text-slate-600">
              You'll be removed from the participant list for <strong>{withdrawing.name}</strong>. You can join again later while it's still open.
            </p>
            <div className="mt-5 flex justify-end gap-2">
              <Button variant="secondary" size="sm" onClick={() => setWithdrawing(null)}>Keep my slot</Button>
              <Button variant="danger" size="sm" onClick={() => withdraw.mutate(withdrawing.id)} disabled={withdraw.isPending}>
                {withdraw.isPending ? 'Withdrawing…' : 'Withdraw'}
              </Button>
            </div>
          </>
        )}
      </Modal>
    </div>
  )
}

function Row({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="flex gap-3">
      <dt className="w-16 shrink-0 text-slate-400">{label}</dt>
      <dd className="min-w-0">{children}</dd>
    </div>
  )
}
