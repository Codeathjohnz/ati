import { useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { certificatesApi } from '../../api/certificates'
import { LoadingBlock } from '../../components/ui'

export default function VerifyCertificate() {
  const { certificateNumber } = useParams<{ certificateNumber: string }>()
  const navigate = useNavigate()
  const [typed, setTyped] = useState('')

  function lookUp(e: FormEvent) {
    e.preventDefault()
    const number = typed.trim().toUpperCase()
    if (number) navigate(`/verify/${encodeURIComponent(number)}`)
  }

  const { data, isLoading } = useQuery({
    queryKey: ['verify', certificateNumber],
    queryFn: () => certificatesApi.verify(certificateNumber ?? ''),
    enabled: !!certificateNumber,
  })

  return (
    <div className="flex min-h-screen items-center justify-center bg-slate-50 px-4">
      <div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
        <div className="mb-4 flex h-12 w-12 items-center justify-center rounded-xl bg-brand-600 mx-auto">
          <img src="/logo.png" alt="Digital Trainee Tracker logo" className="h-10 w-10 object-contain" />
        </div>
        <p className="text-xs font-semibold uppercase tracking-[0.2em] text-brand-700">Digital Trainee Tracker</p>
        <h1 className="mt-2 text-lg font-semibold text-slate-900">Certificate Verification</h1>

        {!certificateNumber && (
          <form onSubmit={lookUp} className="mt-6 space-y-3 text-left">
            <p className="text-center text-sm text-slate-500">
              Scan the QR code on the certificate, or type its certificate number below.
            </p>
            <input
              value={typed}
              onChange={(e) => setTyped(e.target.value)}
              placeholder="e.g. ATI-CARAGA-2026-000023"
              aria-label="Certificate number"
              className="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-100"
            />
            <button
              type="submit"
              disabled={!typed.trim()}
              className="w-full rounded-lg bg-brand-600 px-3 py-2.5 text-sm font-medium text-white hover:bg-brand-700 disabled:opacity-50"
            >
              Verify certificate
            </button>
          </form>
        )}

        <div className="mt-6">
          {isLoading && <LoadingBlock label="Checking certificate…" />}

          {!isLoading && data?.valid && (
            <div className="space-y-4">
              <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-green-100 text-2xl text-green-700">✓</div>
              <p className="text-base font-semibold text-green-700">This certificate is genuine</p>
              <div className="rounded-lg border border-slate-200 bg-slate-50 p-4 text-left text-sm">
                <Row label="Issued to" value={data.trainee_name} />
                <Row label="Certificate No." value={data.certificate_number} />
                {data.tmis_code && <Row label="TMIS Code" value={data.tmis_code} />}
                <Row label="Issued" value={data.issued_at} />
                <Row label="Training" value={data.training_program_name} />
                {data.training_start_date && (
                  <Row
                    label="Held on"
                    value={[data.training_start_date, data.training_end_date].filter((d, i, a) => d && a.indexOf(d) === i).join(' – ')}
                  />
                )}
                {data.venue && <Row label="Venue" value={data.venue} />}
                <Row label="Issued by" value={data.issued_by} />
              </div>
              {data.chain_levels && data.chain_levels.length > 0 && (
                <div className="rounded-lg border border-slate-200 text-left text-sm">
                  {data.chain_levels.map((l) => (
                    <div key={l.chain_level} className="flex justify-between border-b border-slate-100 px-4 py-2 last:border-0">
                      <span className="text-slate-600">{l.chain_level}</span>
                      <span className="text-slate-800">{l.date_attended}</span>
                    </div>
                  ))}
                </div>
              )}
            </div>
          )}

          {!isLoading && data && !data.valid && (
            <div className="space-y-3">
              <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-red-100 text-2xl text-red-700">✕</div>
              <p className="text-base font-semibold text-red-700">Certificate not found</p>
              <p className="text-sm text-slate-500">
                No valid certificate matches "{certificateNumber}". Double-check the number, or it may not exist in our records.
              </p>
            </div>
          )}
        </div>

        {certificateNumber && (
          <Link to="/verify" className="mt-6 inline-block text-xs font-medium text-brand-700 hover:underline">
            Verify another certificate
          </Link>
        )}
        <p className="mt-8 text-xs text-slate-400">Agricultural Training Institute &mdash; Regional Training Center XIII, Los Angeles, Butuan City</p>
      </div>
    </div>
  )
}

function Row({ label, value }: { label: string; value?: string }) {
  return (
    <div className="flex items-start justify-between gap-3 border-b border-slate-200 py-2 last:border-0">
      <span className="shrink-0 text-slate-500">{label}</span>
      <span className="text-right font-medium text-slate-800">{value}</span>
    </div>
  )
}
