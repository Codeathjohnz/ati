import { useEffect, useRef } from 'react'
import { useLocation } from 'react-router-dom'

/** The hashed bundle this tab is running, e.g. /assets/index-AbC123.js (absent in dev). */
function currentBundle(): string | null {
  const script = document.querySelector<HTMLScriptElement>('script[type="module"][src*="/assets/index-"]')
  return script ? new URL(script.src).pathname : null
}

/**
 * Keeps open tabs on the latest deploy. Moving between pages never reloads
 * a single-page app, so a tab opened before a deploy would keep showing the
 * old screens. Every few minutes (and when the tab regains focus) this checks
 * whether index.html now points at a different bundle; if it does, the next
 * page change does a full reload — never in the middle of filling a form.
 */
export default function UpdateReloader() {
  const location = useLocation()
  const outdated = useRef(false)
  const first = useRef(true)

  useEffect(() => {
    const running = currentBundle()
    if (!running) return
    const check = async () => {
      try {
        const html = await (await fetch('/', { cache: 'no-store' })).text()
        const latest = html.match(/\/assets\/index-[^"']+\.js/)?.[0]
        if (latest && latest !== running) outdated.current = true
      } catch {
        // Offline or a deploy in progress: try again next time.
      }
    }
    const timer = window.setInterval(check, 3 * 60 * 1000)
    const onFocus = () => void check()
    window.addEventListener('focus', onFocus)
    void check()
    return () => {
      window.clearInterval(timer)
      window.removeEventListener('focus', onFocus)
    }
  }, [])

  useEffect(() => {
    if (first.current) {
      first.current = false
      return
    }
    if (outdated.current) window.location.reload()
  }, [location.pathname])

  return null
}
