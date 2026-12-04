import { useEffect, useRef, useState } from 'react'
import { Button } from './ui'

const MAX_BYTES = 10 * 1024 * 1024

/**
 * Poster field for the training form. Holds the choice locally — the parent
 * uploads it after the training itself is saved (a new training has no id
 * until then).
 */
export default function PosterPicker({
  currentUrl,
  file,
  removed,
  onPick,
  onRemove,
}: {
  currentUrl: string | null | undefined
  file: File | null
  removed: boolean
  onPick: (file: File) => void
  onRemove: () => void
}) {
  const input = useRef<HTMLInputElement>(null)
  const [preview, setPreview] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (!file) {
      setPreview(null)
      return
    }
    const url = URL.createObjectURL(file)
    setPreview(url)
    return () => URL.revokeObjectURL(url)
  }, [file])

  const shown = preview ?? (removed ? null : currentUrl ?? null)

  const choose = (f: File | undefined) => {
    if (!f) return
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) {
      setError('Choose a JPG, PNG or WebP image.')
      return
    }
    if (f.size > MAX_BYTES) {
      setError('The poster must be 10 MB or smaller.')
      return
    }
    setError(null)
    onPick(f)
  }

  return (
    <div>
      <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={(e) => { choose(e.target.files?.[0]); e.target.value = '' }} />
      {shown ? (
        <div className="flex items-start gap-4">
          <img src={shown} alt="Training poster" className="h-40 w-32 shrink-0 rounded-lg border border-slate-200 bg-slate-50 object-cover" />
          <div className="space-y-2 text-sm">
            <p className="text-slate-600">{file ? `New poster: ${file.name}` : 'Current poster'}</p>
            <div className="flex gap-2">
              <Button type="button" size="sm" variant="secondary" onClick={() => input.current?.click()}>Change</Button>
              <Button type="button" size="sm" variant="ghost" onClick={onRemove}>Remove</Button>
            </div>
            <p className="text-xs text-slate-400">Shown to trainees on Upcoming Trainings and the QR sign-up page.</p>
          </div>
        </div>
      ) : (
        <button
          type="button"
          onClick={() => input.current?.click()}
          onDragOver={(e) => e.preventDefault()}
          onDrop={(e) => { e.preventDefault(); choose(e.dataTransfer.files?.[0]) }}
          className="flex w-full flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-center text-sm text-slate-500 transition hover:border-brand-400 hover:bg-brand-50"
        >
          <span className="text-2xl" aria-hidden>🖼️</span>
          <span className="font-medium text-slate-700">Add a poster</span>
          <span className="text-xs">Click or drop a JPG, PNG or WebP (up to 10 MB). Portrait posters look best.</span>
        </button>
      )}
      {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
    </div>
  )
}
