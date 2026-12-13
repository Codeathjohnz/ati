import { useState, type ReactNode } from 'react'
import { NavLink, useLocation } from 'react-router-dom'
import clsx from 'clsx'
import { useAuth } from '../context/AuthContext'
import { ErrorBoundary } from './ErrorBoundary'
import { HelpBubble } from './HelpBubble'
import NotificationBell from './NotificationBell'
import { Button, Modal } from './ui'

export interface NavItem {
  to: string
  label: string
  icon: ReactNode
}

const roleLabels: Record<string, string> = {
  admin: 'Administrator',
  project_officer: 'Project Officer',
  trainee: 'Trainee',
  resource_person: 'Resource Person',
}

/**
 * Each role gets its own accent so it's obvious at a glance whose screen this
 * is: Trainee = green (the ATI brand), Project Officer = blue, Admin = purple.
 * Full class names are spelled out so Tailwind keeps them.
 */
const roleThemes: Record<string, { stripe: string; active: string; pill: string; avatar: string }> = {
  trainee: {
    stripe: 'bg-emerald-600',
    active: 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-200',
    pill: 'bg-emerald-100 text-emerald-800',
    avatar: 'bg-emerald-600 text-white',
  },
  project_officer: {
    stripe: 'bg-blue-600',
    active: 'bg-blue-50 text-blue-700 ring-1 ring-inset ring-blue-200',
    pill: 'bg-blue-100 text-blue-800',
    avatar: 'bg-blue-600 text-white',
  },
  resource_person: {
    stripe: 'bg-amber-500',
    active: 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-200',
    pill: 'bg-amber-100 text-amber-800',
    avatar: 'bg-amber-500 text-white',
  },
  admin: {
    stripe: 'bg-violet-600',
    active: 'bg-violet-50 text-violet-700 ring-1 ring-inset ring-violet-200',
    pill: 'bg-violet-100 text-violet-800',
    avatar: 'bg-violet-600 text-white',
  },
}

export function AppShell({ navItems, children, badge }: { navItems: NavItem[]; children: ReactNode; badge: string }) {
  const { user, logout } = useAuth()
  const [mobileOpen, setMobileOpen] = useState(false)
  const [confirmLogoutOpen, setConfirmLogoutOpen] = useState(false)
  const [loggingOut, setLoggingOut] = useState(false)
  const location = useLocation()
  const theme = roleThemes[user?.role ?? ''] ?? roleThemes.trainee

  const handleConfirmLogout = async () => {
    setLoggingOut(true)
    try {
      await logout()
    } finally {
      setLoggingOut(false)
      setConfirmLogoutOpen(false)
    }
  }

  return (
    <div className="flex min-h-screen bg-slate-50">
      {/* Sidebar */}
      <aside
        className={clsx(
          'fixed inset-y-0 left-0 z-40 w-64 transform border-r border-slate-200 bg-white transition-transform md:static md:translate-x-0',
          mobileOpen ? 'translate-x-0' : '-translate-x-full',
        )}
      >
        <div className={clsx('h-1', theme.stripe)} />
        <div className="flex h-16 items-center gap-2 border-b border-slate-100 px-5">
          <img src="/logo.png" alt="Digital Trainee Tracker logo" className="h-8 w-8 shrink-0 rounded-lg object-contain" />
          <div className="min-w-0">
            <p className="truncate text-sm font-semibold leading-tight text-slate-900">Digital Trainee Tracker</p>
            <span className={clsx('mt-0.5 inline-block rounded-full px-2 py-px text-[10px] font-semibold uppercase tracking-wide', theme.pill)}>{badge}</span>
          </div>
        </div>
        {/* Phones show only the avatar in the header, so the name lives in the menu there. */}
        <div className="border-b border-slate-100 px-5 py-3 sm:hidden">
          <p className="truncate text-sm font-medium text-slate-900">{user?.name}</p>
          <p className="text-xs text-slate-500">{user ? roleLabels[user.role] : ''}</p>
        </div>
        <nav className="flex flex-col gap-1 p-3">
          {navItems.map((item) => (
            <NavLink
              key={item.to}
              to={item.to}
              end={item.to.split("/").length === 2}
              onClick={() => setMobileOpen(false)}
              className={({ isActive }) =>
                clsx(
                  'flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                  isActive ? theme.active : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                )
              }
            >
              <span className="text-base">{item.icon}</span>
              {item.label}
            </NavLink>
          ))}
        </nav>
      </aside>

      {mobileOpen && (
        <div className="fixed inset-0 z-30 bg-slate-900/30 md:hidden" onClick={() => setMobileOpen(false)} />
      )}

      {/* Main */}
      <div className="flex min-w-0 flex-1 flex-col">
        <div className={clsx('h-1', theme.stripe)} />
        <header className="flex h-16 items-center justify-between gap-2 border-b border-slate-200 bg-white px-3 sm:px-4 md:px-6">
          <button className="rounded-md p-2 text-slate-500 hover:bg-slate-100 md:hidden" onClick={() => setMobileOpen(true)}>
            ☰
          </button>
          <div className="hidden md:block" />
          <div className="flex min-w-0 items-center gap-2 sm:gap-3">
            {user?.role === 'trainee' && <NotificationBell upcomingPath="/trainee/upcoming-training" />}
            <div className="hidden min-w-0 text-right sm:block">
              <p className="truncate text-sm font-medium leading-tight text-slate-900">{user?.name}</p>
              <span className={clsx('inline-block rounded-full px-2 py-px text-[11px] font-medium leading-tight', theme.pill)}>{user ? roleLabels[user.role] : ''}</span>
            </div>
            <div title={user ? `${user.name} · ${roleLabels[user.role]}` : undefined} className={clsx('flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-semibold', theme.avatar)}>
              {user?.name?.charAt(0).toUpperCase()}
            </div>
            <button
              onClick={() => setConfirmLogoutOpen(true)}
              className="shrink-0 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50 sm:px-3"
            >
              Log out
            </button>
          </div>
        </header>
        <main className="flex-1 overflow-x-hidden p-3 pb-24 sm:p-4 sm:pb-24 md:p-6">
          <ErrorBoundary key={location.pathname}>{children}</ErrorBoundary>
        </main>
      </div>

      <Modal open={confirmLogoutOpen} onClose={() => setConfirmLogoutOpen(false)} title="Log out?">
        <p className="text-sm text-slate-600">
          You'll need to sign in again to access your {user ? roleLabels[user.role] : ''} dashboard.
        </p>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" size="sm" onClick={() => setConfirmLogoutOpen(false)} disabled={loggingOut}>
            Cancel
          </Button>
          <Button variant="danger" size="sm" onClick={handleConfirmLogout} disabled={loggingOut}>
            {loggingOut ? 'Logging out…' : 'Log out'}
          </Button>
        </div>
      </Modal>

      <HelpBubble />
    </div>
  )
}
