import type { RpTrainingStatus } from '../../api/monitoring'
import { Badge } from '../../components/ui'

const STATUS: Record<RpTrainingStatus, { label: string; tone: 'blue' | 'amber' | 'green' | 'slate' }> = {
  upcoming: { label: 'Upcoming', tone: 'blue' },
  ongoing: { label: 'Ongoing now', tone: 'amber' },
  completed: { label: 'Completed', tone: 'green' },
  cancelled: { label: 'Cancelled', tone: 'slate' },
}

export function TrainingStatusBadge({ status }: { status: RpTrainingStatus }) {
  const s = STATUS[status] ?? STATUS.upcoming
  return <Badge tone={s.tone}>{s.label}</Badge>
}

export function dateRange(start: string | null, end: string | null): string {
  if (!start) return 'Date to be announced'
  const fmt = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' })
  return end && end !== start ? `${fmt(start)} – ${fmt(end)}` : fmt(start)
}
