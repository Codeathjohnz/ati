import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import jsQR from 'jsqr'
import { Button, Card } from '../../components/ui'

/**
 * Trainee: scans the training's attendance QR code with the phone camera,
 * right inside the app, and hands the code to the /attend page that records
 * the attendance. Uses the browser's built-in barcode reader when there is
 * one (most Android phones), and jsQR otherwise (e.g. iPhone Safari).
 */
export default function ScanAttendance() {
  const navigate = useNavigate()
  const videoRef = useRef<HTMLVideoElement>(null)
  const canvasRef = useRef<HTMLCanvasElement>(null)
  const [status, setStatus] = useState<'starting' | 'scanning' | 'denied' | 'unsupported' | 'wrong-code'>('starting')

  useEffect(() => {
    let stream: MediaStream | null = null
    let frame = 0
    let stopped = false

    const detector =
      'BarcodeDetector' in window
        ? new (window as unknown as { BarcodeDetector: new (o: { formats: string[] }) => { detect: (s: CanvasImageSource) => Promise<{ rawValue: string }[]> } }).BarcodeDetector({ formats: ['qr_code'] })
        : null

    function handle(text: string) {
      // The attendance QR holds a link like https://…/attend?token=…
      const token = (() => {
        try {
          const url = new URL(text)
          return url.pathname.endsWith('/attend') ? url.searchParams.get('token') : null
        } catch {
          return null
        }
      })()
      if (token) {
        stopped = true
        navigate(`/attend?token=${encodeURIComponent(token)}`)
        return true
      }
      setStatus('wrong-code')
      return false
    }

    async function tick() {
      if (stopped) return
      const video = videoRef.current
      const canvas = canvasRef.current
      if (video && canvas && video.readyState === video.HAVE_ENOUGH_DATA) {
        let text: string | null = null
        if (detector) {
          const codes = await detector.detect(video).catch(() => [])
          text = codes[0]?.rawValue ?? null
        } else {
          const w = video.videoWidth
          const h = video.videoHeight
          canvas.width = w
          canvas.height = h
          const ctx = canvas.getContext('2d', { willReadFrequently: true })
          if (ctx) {
            ctx.drawImage(video, 0, 0, w, h)
            text = jsQR(ctx.getImageData(0, 0, w, h).data, w, h)?.data ?? null
          }
        }
        if (text && handle(text)) return
      }
      frame = requestAnimationFrame(tick)
    }

    async function start() {
      if (!navigator.mediaDevices?.getUserMedia) {
        setStatus('unsupported')
        return
      }
      try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
        if (stopped) return
        const video = videoRef.current
        if (video) {
          video.srcObject = stream
          await video.play()
        }
        setStatus('scanning')
        frame = requestAnimationFrame(tick)
      } catch {
        setStatus('denied')
      }
    }

    start()
    return () => {
      stopped = true
      cancelAnimationFrame(frame)
      stream?.getTracks().forEach((t) => t.stop())
    }
  }, [navigate])

  return (
    <div className="mx-auto max-w-md space-y-4">
      <div>
        <h1 className="text-xl font-semibold text-slate-900">Scan attendance QR</h1>
        <p className="text-sm text-slate-500">Point your camera at the attendance QR code your Project Officer is showing.</p>
      </div>

      <Card className="overflow-hidden">
        <div className="relative aspect-square bg-slate-900">
          <video ref={videoRef} className="h-full w-full object-cover" playsInline muted />
          <canvas ref={canvasRef} className="hidden" />
          {status === 'scanning' && (
            <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
              <div className="h-3/5 w-3/5 rounded-2xl border-4 border-white/80 shadow-[0_0_0_9999px_rgba(0,0,0,0.35)]" />
            </div>
          )}
          {status === 'starting' && <Overlay>Starting the camera…</Overlay>}
          {status === 'denied' && <Overlay>Camera access was blocked. Allow camera access for this site in your browser settings, then try again.</Overlay>}
          {status === 'unsupported' && <Overlay>This browser can't open the camera. Scan the QR code with your phone's camera app instead.</Overlay>}
        </div>
        <div className="space-y-2 px-4 py-3 text-sm">
          {status === 'wrong-code' && (
            <p className="text-amber-700">That isn't an attendance QR code. Make sure you're scanning the attendance code, not the registration code.</p>
          )}
          {status === 'scanning' && <p className="text-slate-500">Hold steady — your attendance is recorded as soon as the code is read.</p>}
          {(status === 'denied' || status === 'unsupported') && (
            <Button size="sm" onClick={() => window.location.reload()}>Try again</Button>
          )}
        </div>
      </Card>

      <Link to="/trainee/training-history" className="block text-center text-sm text-brand-700 hover:underline">My training history</Link>
    </div>
  )
}

function Overlay({ children }: { children: React.ReactNode }) {
  return <div className="absolute inset-0 flex items-center justify-center p-6 text-center text-sm text-white/90">{children}</div>
}
