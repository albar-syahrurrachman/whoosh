import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useAuth } from '../auth/useAuth'
import { StatusMessage } from './StatusMessage'

export function ProtectedRoute() {
  const { user, isChecking } = useAuth()
  const location = useLocation()

  if (isChecking) {
    return <StatusMessage title="Memeriksa sesi..." />
  }

  if (!user) {
    return <Navigate
      to="/masuk"
      replace
      state={{
        from: location.pathname + location.search,
        selection: location.state,
      }}
    />
  }

  return <Outlet />
}
