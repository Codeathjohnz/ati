import { useEffect, useState } from 'react'

/**
 * Makes the SPA installable ("download the app") without an app store.
 * Chrome/Edge/Samsung Internet on Android fire `beforeinstallprompt`, which
 * we stash so a button can trigger the native install dialog later. iOS
 * Safari has no such event — there the UI shows "Add to Home Screen" steps.
 */

interface BeforeInstallPromptEvent extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

let deferredPrompt: BeforeInstallPromptEvent | null = null
const listeners = new Set<() => void>()
const notify = () => listeners.forEach((fn) => fn())

if (typeof window !== 'undefined') {
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault()
    deferredPrompt = e as BeforeInstallPromptEvent
    notify()
  })
  window.addEventListener('appinstalled', () => {
    deferredPrompt = null
    notify()
  })

  if ('serviceWorker' in navigator && (import.meta.env.PROD || location.hostname === 'localhost')) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('/sw.js').catch(() => {
        /* installability is a nice-to-have; the site works without it */
      })
    })
  }
}

export function isRunningAsApp(): boolean {
  return (
    window.matchMedia('(display-mode: standalone)').matches ||
    (navigator as Navigator & { standalone?: boolean }).standalone === true
  )
}

export function isIos(): boolean {
  return /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
}

export function useInstallPrompt() {
  const [canPrompt, setCanPrompt] = useState(deferredPrompt !== null)

  useEffect(() => {
    const update = () => setCanPrompt(deferredPrompt !== null)
    listeners.add(update)
    return () => {
      listeners.delete(update)
    }
  }, [])

  const promptInstall = async (): Promise<boolean> => {
    if (!deferredPrompt) return false
    await deferredPrompt.prompt()
    const { outcome } = await deferredPrompt.userChoice
    deferredPrompt = null
    notify()
    return outcome === 'accepted'
  }

  return { canPrompt, promptInstall }
}
