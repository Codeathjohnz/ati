import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react'
import { authApi, type LoginPayload } from '../api/auth'
import { getStoredToken, registerUnauthorizedHandler, setStoredToken } from '../api/client'
import type { User } from '../types'

interface AuthContextValue {
  user: User | null
  isLoading: boolean
  isAuthenticated: boolean
  login: (payload: LoginPayload) => Promise<User>
  loginWithGoogle: (credential: string) => Promise<User>
  /** Adopt a session the API already issued (e.g. right after self sign-up). */
  startSession: (token: string, user: User) => void
  logout: () => Promise<void>
}

const AuthContext = createContext<AuthContextValue | undefined>(undefined)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null)
  const [isLoading, setIsLoading] = useState(true)

  const clearSession = useCallback(() => {
    setStoredToken(null)
    setUser(null)
  }, [])

  useEffect(() => {
    registerUnauthorizedHandler(clearSession)
  }, [clearSession])

  useEffect(() => {
    const token = getStoredToken()
    if (!token) {
      setIsLoading(false)
      return
    }

    authApi
      .me()
      .then(setUser)
      .catch(() => setStoredToken(null))
      .finally(() => setIsLoading(false))
  }, [])

  const login = useCallback(async (payload: LoginPayload) => {
    const { token, user: loggedInUser } = await authApi.login(payload)
    setStoredToken(token)
    setUser(loggedInUser)
    return loggedInUser
  }, [])

  const loginWithGoogle = useCallback(async (credential: string) => {
    const { token, user: loggedInUser } = await authApi.google(credential)
    setStoredToken(token)
    setUser(loggedInUser)
    return loggedInUser
  }, [])

  const startSession = useCallback((token: string, newUser: User) => {
    setStoredToken(token)
    setUser(newUser)
  }, [])

  const logout = useCallback(async () => {
    try {
      await authApi.logout()
    } finally {
      clearSession()
    }
  }, [clearSession])

  return (
    <AuthContext.Provider value={{ user, isLoading, isAuthenticated: !!user, login, loginWithGoogle, startSession, logout }}>
      {children}
    </AuthContext.Provider>
  )
}

export function useAuth() {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth must be used within an AuthProvider')
  return ctx
}
