import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { trainingProgramsApi } from '../api/trainingPrograms'
import type { TrainingProgram } from '../types'
import RegistrationQrPanel from './RegistrationQrPanel'
import { Badge, Button, Input, LoadingBlock } from './ui'

const statusTone: Record<string, 'blue' | 'amber' | 'green' | 'red'> = {
  upcoming: 'blue',
  ongoing: 'amber',
  completed: 'green',
  cancelled: 'red',
}

/** Trainees page shortcut: pick a training, then show its Registration QR. */
export default function RegistrationQrPicker() {
  const [search, setSearch] = useState('')
  const [picked, setPicked] = useState<TrainingProgram | null>(null)

  const { data, isLoading } = useQuery({
    queryKey: ['training-programs', 'qr-picker', search],
    queryFn: () => trainingProgramsApi.list({ q: search || undefined, per_page: 50 }),
    enabled: picked === null,
  })

  if (picked) {
    return (
      <div className="space-y-3">
        <button type="button" onClick={() => setPicked(null)} className="text-xs font-medium text-brand-700 underline">
          ← Choose a different training
        </button>
        <p className="text-sm font-semibold text-slate-900">{picked.name}</p>
        <RegistrationQrPanel program={picked} />
      </div>
    )
  }

  // Upcoming/ongoing first: those are the ones people register for.
  const order = ['upcoming', 'ongoing', 'completed', 'cancelled']
  const programs = [...(data?.data ?? [])].sort((a, b) => order.indexOf(a.status) - order.indexOf(b.status))

  return (
    <div className="space-y-3">
      <p className="text-sm text-slate-600">
        Which training should new trainees register for? They'll create their own account by scanning the QR code.
      </p>
      <Input placeholder="Search training programs…" value={search} onChange={(e) => setSearch(e.target.value)} autoFocus />
      {isLoading && <LoadingBlock />}
      <div className="max-h-80 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200">
        {programs.map((p) => (
          <div key={p.id} className="flex items-center justify-between gap-3 px-3 py-2.5 text-sm">
            <div className="min-w-0">
              <p className="truncate font-medium text-slate-800" title={p.name}>{p.name}</p>
              <p className="text-xs text-slate-400">{p.start_date}</p>
            </div>
            <div className="flex shrink-0 items-center gap-2">
              <Badge tone={statusTone[p.status] ?? 'slate'}>{p.status}</Badge>
              <Button size="sm" onClick={() => setPicked(p)}>Get QR</Button>
            </div>
          </div>
        ))}
        {!isLoading && programs.length === 0 && <p className="py-6 text-center text-sm text-slate-400">No training programs found.</p>}
      </div>
    </div>
  )
}
