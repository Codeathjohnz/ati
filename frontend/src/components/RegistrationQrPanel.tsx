import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { joinApi } from '../api/join'
import { extractErrorMessage } from '../api/client'
import type { TrainingProgram } from '../types'
import { Button, ErrorBlock, LoadingBlock, Select } from './ui'

const VALIDITY_OPTIONS = [
  { days: 7, label: '7 days' },
  { days: 30, label: '30 days' },
  { days: 90, label: '90 days' },
]

function slug(name: string) {
  return name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60) || 'training'
}

/**
 * Officer-facing: the Registration QR for one training program, plus every
 * way to get it to trainees — native share sheet (Messenger, SMS, etc. on
 * phones), copy link, download the image, or print a poster.
 */
export default function RegistrationQrPanel({ program }: { program: TrainingProgram }) {
  const [days, setDays] = useState(30)
  const [notice, setNotice] = useState<string | null>(null)

  const { data, isLoading, error } = useQuery({
    queryKey: ['training-programs', program.id, 'registration-qr', days],
    queryFn: () => joinApi.generateQr(program.id, days),
  })

  const flash = (msg: string) => {
    setNotice(msg)
    window.setTimeout(() => setNotice(null), 2500)
  }

  const shareText = `Register for "${program.name}" (ATI-Caraga). Scan the QR code or open this link to create your trainee account:`

  const copyLink = async () => {
    if (!data) return
    try {
      await navigator.clipboard.writeText(data.join_url)
      flash('Link copied — paste it in Messenger, SMS or email.')
    } catch {
      window.prompt('Copy this registration link:', data.join_url)
    }
  }

  const share = async () => {
    if (!data) return
    try {
      const blob = await (await fetch(data.qr_data_uri)).blob()
      const file = new File([blob], `register-${slug(program.name)}.png`, { type: 'image/png' })
      if (navigator.canShare?.({ files: [file] })) {
        await navigator.share({ title: program.name, text: `${shareText} ${data.join_url}`, files: [file] })
        return
      }
      if (navigator.share) {
        await navigator.share({ title: program.name, text: shareText, url: data.join_url })
        return
      }
      await copyLink()
    } catch (e) {
      if ((e as DOMException)?.name !== 'AbortError') await copyLink()
    }
  }

  const download = () => {
    if (!data) return
    const a = document.createElement('a')
    a.href = data.qr_data_uri
    a.download = `register-${slug(program.name)}.png`
    a.click()
  }

  const printPoster = () => {
    if (!data) return
    const w = window.open('', '_blank', 'width=720,height=960')
    if (!w) return
    const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!)
    const dates = [program.start_date, program.end_date].filter(Boolean).filter((d, i, a) => a.indexOf(d) === i).join(' – ')
    w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>Register — ${esc(program.name)}</title>
      <style>body{font-family:Inter,Arial,sans-serif;text-align:center;color:#0f172a;padding:48px 32px}
      h1{font-size:28px;margin:8px 0 4px}p{margin:4px 0;color:#475569}.qr{width:340px;height:340px;margin:28px auto}
      .k{font-size:12px;letter-spacing:.2em;text-transform:uppercase;color:#15803d;font-weight:700}
      ol{display:inline-block;text-align:left;font-size:16px;color:#334155;line-height:1.7}</style></head><body>
      <img src="${window.location.origin}/logo.png" width="72" alt="">
      <div class="k">ATI-Caraga · Digital Trainee Tracker</div>
      <h1>${esc(program.name)}</h1>${dates ? `<p>${esc(dates)}</p>` : ''}${program.venue ? `<p>${esc(program.venue)}</p>` : ''}
      <img class="qr" src="${data.qr_data_uri}" alt="Registration QR code">
      <ol><li>Open your phone camera and point it at the QR code.</li><li>Tap the link that appears.</li>
      <li>Download the app or continue in the browser, then create your account.</li></ol>
      <p style="margin-top:24px;font-size:12px">Valid until ${esc(new Date(data.expires_at).toLocaleDateString())}</p>
      <script>window.onload=()=>{window.print()}</script></body></html>`)
    w.document.close()
  }

  return (
    <div className="space-y-4">
      <p className="text-sm text-slate-600">
        Share this with trainees. Scanning it lets them <strong>create their own account</strong> (in the app or the browser) and
        registers them for this training automatically.
      </p>

      {isLoading && <LoadingBlock />}
      {error && <ErrorBlock message={extractErrorMessage(error, 'Could not generate the registration QR.')} />}

      {data && (
        <>
          <div className="flex flex-col items-center gap-2">
            <img src={data.qr_data_uri} alt="Registration QR code" className="h-60 w-60 rounded-lg border border-slate-200" />
            <p className="text-xs text-slate-400">Valid until {new Date(data.expires_at).toLocaleString()}</p>
          </div>

          <div className="grid grid-cols-2 gap-2">
            <Button onClick={share}>Share</Button>
            <Button variant="secondary" onClick={copyLink}>Copy link</Button>
            <Button variant="secondary" onClick={download}>Download QR</Button>
            <Button variant="secondary" onClick={printPoster}>Print poster</Button>
          </div>

          {notice && <p className="text-center text-xs font-medium text-green-700">{notice}</p>}

          <div className="flex items-center justify-between gap-3 border-t border-slate-100 pt-3 text-sm">
            <span className="text-slate-500">Link stays valid for</span>
            <Select value={days} onChange={(e) => setDays(Number(e.target.value))} className="w-32">
              {VALIDITY_OPTIONS.map((o) => <option key={o.days} value={o.days}>{o.label}</option>)}
            </Select>
          </div>
        </>
      )}
    </div>
  )
}
