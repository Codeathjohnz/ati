import { Outlet } from 'react-router-dom'
import { AppShell } from '../components/AppShell'

const navItems = [
  { to: '/resource-person', label: 'My Trainings & Ratings', icon: '🧑‍🏫' },
]

export default function ResourcePersonLayout() {
  return (
    <AppShell navItems={navItems} badge="Resource Person">
      <Outlet />
    </AppShell>
  )
}
