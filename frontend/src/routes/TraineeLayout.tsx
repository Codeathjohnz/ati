import { Outlet } from 'react-router-dom'
import { AppShell } from '../components/AppShell'

const navItems = [
  { to: '/trainee', label: 'Dashboard', icon: '🏠' },
  { to: '/trainee/scan', label: 'Scan Attendance QR', icon: '📷' },
  { to: '/trainee/training-history', label: 'Training History', icon: '📚' },
  { to: '/trainee/documents', label: 'My Documents', icon: '📄' },
  { to: '/trainee/upcoming-training', label: 'Upcoming Trainings', icon: '📅' },
  { to: '/trainee/activity-history', label: 'Activity History', icon: '🕒' },
  { to: '/trainee/help', label: 'Help', icon: '❓' },
]

export default function TraineeLayout() {
  return (
    <AppShell navItems={navItems} badge="Trainee">
      <Outlet />
    </AppShell>
  )
}
