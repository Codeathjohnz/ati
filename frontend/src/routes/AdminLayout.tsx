import { Outlet } from 'react-router-dom'
import { AppShell } from '../components/AppShell'

const navItems = [
  { to: '/admin', label: 'Dashboard', icon: '📊' },
  { to: '/admin/users', label: 'User Accounts', icon: '👥' },
  { to: '/admin/training-programs', label: 'Training Programs', icon: '📚' },
  { to: '/admin/compliance-tracker', label: 'Document Compliance', icon: '📋' },
  { to: '/admin/rp-rankings', label: 'RP Rankings', icon: '🏆' },
  { to: '/admin/competency-standards', label: 'Competency Standards', icon: '📐' },
  { to: '/admin/audit-logs', label: 'Audit Logs', icon: '📜' },
  { to: '/admin/storage', label: 'Storage Monitor', icon: '💾' },
  { to: '/admin/reports', label: 'Reports', icon: '📁' },
  { to: '/admin/help', label: 'Help', icon: '❓' },
]

export default function AdminLayout() {
  return (
    <AppShell navItems={navItems} badge="Administrator">
      <Outlet />
    </AppShell>
  )
}
