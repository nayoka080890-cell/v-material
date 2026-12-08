import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useState,
  type ReactNode,
} from 'react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import api from '@/lib/api'

export interface Permission {
  id: number
  name: string
}

export interface Role {
  id: number
  name: string
  permissions: Permission[]
}

export interface AuthUser {
  id: number
  name: string
  email: string
  status: string
  role: Role | null
}

interface AuthContextValue {
  user: AuthUser | null
  isLoading: boolean
  login: (email: string, password: string) => Promise<void>
  logout: () => Promise<void>
}

const AuthContext = createContext<AuthContextValue | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null)
  const [isLoading, setIsLoading] = useState(() => Boolean(sessionStorage.getItem('auth_token')))

  const fetchUser = useCallback(async () => {
    const { data } = await api.get<AuthUser>('/api/user')
    setUser(data)
  }, [])

  useEffect(() => {
    function handleExpired() {
      setUser(null)
      toast.error('Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.')
    }

    window.addEventListener('auth:expired', handleExpired)
    return () => window.removeEventListener('auth:expired', handleExpired)
  }, [])

  useEffect(() => {
    if (!sessionStorage.getItem('auth_token')) {
      return
    }

    fetchUser().catch((err: unknown) => {
      if (isAxiosError(err) && err.response?.status === 401) {
        sessionStorage.removeItem('auth_token')
      } else {
        toast.error('Không thể kết nối đến máy chủ.')
      }
    }).finally(() => setIsLoading(false))
  }, [fetchUser])

  const login = useCallback(
    async (email: string, password: string) => {
      const { data } = await api.post<{ token: string }>('/api/login', { email, password })
      sessionStorage.setItem('auth_token', data.token)
      try {
        await fetchUser()
      } catch (err) {
        sessionStorage.removeItem('auth_token')
        throw err
      }
    },
    [fetchUser]
  )

  const logout = useCallback(async () => {
    await api.post('/api/logout')
    sessionStorage.removeItem('auth_token')
    setUser(null)
  }, [])

  return (
    <AuthContext.Provider value={{ user, isLoading, login, logout }}>
      {children}
    </AuthContext.Provider>
  )
}

export function useAuth() {
  const context = useContext(AuthContext)
  if (!context) {
    throw new Error('useAuth must be used within an AuthProvider')
  }
  return context
}
