import {
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from 'react'
import { AuthContext } from './auth-context'
import type { AuthContextValue } from './auth-context'
import { apiFetch } from '../lib/api'
import type { AuthData, AuthUser } from '../types/api'

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(() => {
    const stored = localStorage.getItem('whoosh_user')

    return stored ? (JSON.parse(stored) as AuthUser) : null
  })
  const [isChecking, setIsChecking] = useState(Boolean(localStorage.getItem('whoosh_token')))

  useEffect(() => {
    const token = localStorage.getItem('whoosh_token')

    if (!token) {
      return
    }

    apiFetch<AuthUser>('/user')
      .then((response) => {
        setUser(response.data)
        localStorage.setItem('whoosh_user', JSON.stringify(response.data))
      })
      .catch(() => setUser(null))
      .finally(() => {
        queueMicrotask(() => setIsChecking(false))
      })

    const onUnauthorized = () => setUser(null)
    window.addEventListener('whoosh:unauthorized', onUnauthorized)

    return () => window.removeEventListener('whoosh:unauthorized', onUnauthorized)
  }, [])

  const saveAuth = (data: AuthData) => {
    localStorage.setItem('whoosh_token', data.token)
    localStorage.setItem('whoosh_user', JSON.stringify(data.user))
    setUser(data.user)
  }

  const value = useMemo<AuthContextValue>(() => ({
    user,
    isChecking,
    login: async (email, password) => {
      const response = await apiFetch<AuthData>('/login', {
        method: 'POST',
        body: JSON.stringify({ email, password }),
      })
      saveAuth(response.data)
    },
    register: async (name, email, password) => {
      const response = await apiFetch<AuthData>('/register', {
        method: 'POST',
        body: JSON.stringify({
          name,
          email,
          password,
          password_confirmation: password,
        }),
      })
      saveAuth(response.data)
    },
    logout: async () => {
      try {
        await apiFetch('/logout', { method: 'POST' })
      } finally {
        localStorage.removeItem('whoosh_token')
        localStorage.removeItem('whoosh_user')
        setUser(null)
      }
    },
  }), [user, isChecking])

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
