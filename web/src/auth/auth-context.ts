import { createContext } from 'react'
import type { AuthUser } from '../types/api'

export interface AuthContextValue {
  user: AuthUser | null
  isChecking: boolean
  login: (email: string, password: string) => Promise<void>
  register: (name: string, email: string, password: string) => Promise<void>
  logout: () => Promise<void>
}

export const AuthContext = createContext<AuthContextValue | null>(null)
