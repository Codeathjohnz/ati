import { useQuery } from '@tanstack/react-query'
import { trainingRegistrationsApi } from '../api/trainingRegistrations'
import type { TrainingProgram, TrainingRegistration } from '../types'
import { Button, LoadingBlock, sexAge } from './ui'

const COLUMNS: Array<{ label: string; value: (r: TrainingRegistration, i: number) => string }> = [
  { label: '#', value: (_r, i) => String(i + 1) },
  { label: 'Name', value: (r) => r.trainee?.full_name ?? '' },
  { label: 'Sex', value: (r) => r.trainee?.sex ?? '' },
  { label: 'Age', value: (r) => (r.trainee?.age != null ? String(r.trainee.age) : '') },
  { label: 'Contact No.', value: (r) => r.trainee?.contact_number ?? '' },
  { label: 'Email', value: (r) => r.trainee?.email ?? '' },
  { label: 'Barangay', value: (r) => r.trainee?.barangay ?? '' },
  { label: 'City / Municipality', value: (r) => r.trainee?.city_municipality ?? '' },
  { label: 'Province', value: (r) => r.trainee?.province ?? '' },
  { label: 'Organization', value: (r) => r.trainee?.organization_affiliation ?? '' },
  { label: 'Joined on', value: (r) => new Date(r.registered_at).toLocaleDateString() },
]

function slug(name: string) {
  return name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60) || 'training'
}

const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!)

/**
 * The training's master list of participants — everyone who joined (via QR
 * code or the Upcoming Trainings page). Printable / downloadable so the
 * officer can hand the Resource Person their list of respondents.
 */
export default function MasterList({ program }: { program: TrainingProgram }) {
  const { data, isLoading } = useQuery({
    queryKey: ['training-programs', program.id, 'registrations'],
    queryFn: () => trainingRegistrationsApi.forTrainingProgram(program.id),
  })

  const rows = data ?? []

  const downloadCsv = () => {
    const cell = (v: string) => `"${v.replace(/"/g, '""')}"`
    const lines = [
      COLUMNS.map((c) => cell(c.label)).join(','),
      ...rows.map((r, i) => COLUMNS.map((c) => cell(c.value(r, i))).join(',')),
    ]
    // BOM so Excel opens names with ñ correctly.
    const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' })
    const a = document.createElement('a')
    a.href = URL.createObjectURL(blob)
    a.download = `master-list-${slug(program.name)}.csv`
    a.click()
    URL.revokeObjectURL(a.href)
  }

  const print = () => {
    const w = window.open('', '_blank', 'width=1100,height=800')
    if (!w) return
    const dates = [program.start_date, program.end_date].filter((d, i, a) => d && a.indexOf(d) === i).join(' – ')
    w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>Master List — ${esc(program.name)}</title>
      <style>
        @page { size: A4 landscape; margin: 14mm }
        body { font-family: Inter, Arial, sans-serif; color: #0f172a; font-size: 11px }
        .k { font-size: 10px; letter-spacing: .18em; text-transform: uppercase; color: #15803d; font-weight: 700 }
        h1 { font-size: 18px; margin: 4px 0 2px } p { margin: 2px 0; color: #475569 }
        table { width: 100%; border-collapse: collapse; margin-top: 14px }
        th, td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; vertical-align: top }
        th { background: #f1f5f9; font-size: 10px; text-transform: uppercase; letter-spacing: .04em }
        td.sig { width: 110px }
        .foot { margin-top: 28px; display: flex; gap: 80px } .foot div { border-top: 1px solid #0f172a; padding-top: 4px; width: 220px; text-align: center }
      </style></head><body>
      <div class="k">ATI-Caraga · Master List of Participants</div>
      <h1>${esc(program.name)}</h1>
      ${dates ? `<p>${esc(dates)}${program.venue ? ' · ' + esc(program.venue) : ''}</p>` : ''}
      ${program.resource_person_name ? `<p>Resource Person(s): ${esc(program.resource_person_name)}</p>` : ''}
      <p>Total participants: <strong>${rows.length}</strong></p>
      <table><thead><tr>${COLUMNS.filter((c) => c.label !== 'Email').map((c) => `<th>${esc(c.label)}</th>`).join('')}<th>Signature</th></tr></thead>
      <tbody>${rows
        .map((r, i) => `<tr>${COLUMNS.filter((c) => c.label !== 'Email').map((c) => `<td>${esc(c.value(r, i))}</td>`).join('')}<td class="sig"></td></tr>`)
        .join('')}</tbody></table>
      <div class="foot"><div>Prepared by (Project Officer)</div><div>Received by (Resource Person)</div></div>
      <script>window.onload = () => window.print()</script></body></html>`)
    w.document.close()
  }

  if (isLoading) return <LoadingBlock />

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-slate-600">
          <strong className="text-slate-900">{rows.length}</strong> {rows.length === 1 ? 'participant has' : 'participants have'} joined —
          via QR code or the trainees' Upcoming Trainings page.
        </p>
        <div className="flex gap-2">
          <Button size="sm" variant="secondary" onClick={downloadCsv} disabled={rows.length === 0}>Download CSV</Button>
          <Button size="sm" onClick={print} disabled={rows.length === 0}>Print for RP</Button>
        </div>
      </div>

      <div className="overflow-x-auto rounded-lg border border-slate-200">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr>
              <th className="px-3 py-2">#</th>
              <th className="px-3 py-2">Name</th>
              <th className="px-3 py-2">Sex / Age</th>
              <th className="px-3 py-2">Contact</th>
              <th className="px-3 py-2">Address</th>
              <th className="px-3 py-2">Joined</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {rows.map((r, i) => (
              <tr key={r.id}>
                <td className="px-3 py-2 text-slate-400">{i + 1}</td>
                <td className="px-3 py-2 font-medium text-slate-800">{r.trainee?.full_name}</td>
                <td className="px-3 py-2 text-slate-600">{r.trainee ? sexAge(r.trainee) : ''}</td>
                <td className="px-3 py-2 text-slate-600">
                  {r.trainee?.contact_number ?? '—'}
                  {r.trainee?.email && <span className="block text-xs text-slate-400">{r.trainee.email}</span>}
                </td>
                <td className="px-3 py-2 text-slate-600">
                  {[r.trainee?.barangay, r.trainee?.city_municipality].filter(Boolean).join(', ')}
                  <span className="block text-xs text-slate-400">{r.trainee?.province}</span>
                </td>
                <td className="px-3 py-2 text-xs text-slate-500">{new Date(r.registered_at).toLocaleDateString()}</td>
              </tr>
            ))}
            {rows.length === 0 && (
              <tr><td colSpan={6} className="px-3 py-10 text-center text-slate-400">No one has joined this training yet.</td></tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  )
}
