import { PENDING_JOIN_KEY } from '../pages/public/JoinTraining'
import { Navigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { LoadingBlock } from '../components/ui'

/** Sends an authenticated user to their role's home page. */
export default function RoleRedirect() {
  const { user, isLoading } = useAuth()

  if (isLoading) return <LoadingBlock label="Loading…" />

  // An installed app always opens at "/" — if the trainee started from a
  // Registration QR and installed mid-flow, take them back to finish it.
  const pendingJoin = localStorage.getItem(PENDING_JOIN_KEY)
  if (pendingJoin && (!user || user.role === 'trainee')) {
    return <Navigate to={`/join?token=${encodeURIComponent(pendingJoin)}`} replace />
  }

  if (!user) return <Navigate to="/login" replace />

  const destinations: Record<string, string> = {
    admin: '/admin',
    project_officer: '/officer',
    trainee: '/trainee',
    resource_person: '/resource-person',
  }

  return <Navigate to={destinations[user.role] ?? '/login'} replace />
}
