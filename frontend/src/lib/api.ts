import axios from 'axios'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL ?? 'http://localhost:8000',
})

api.interceptors.request.use((config) => {
  const token = sessionStorage.getItem('auth_token')
  if (token) {
    config.headers.set('Authorization', `Bearer ${token}`)
  }
  return config
})

api.interceptors.response.use(undefined, (error: unknown) => {
  if (axios.isAxiosError(error) && error.response?.status === 401) {
    const token = sessionStorage.getItem('auth_token')
    if (token && error.config?.headers.get('Authorization') === `Bearer ${token}`) {
      sessionStorage.removeItem('auth_token')
      window.dispatchEvent(new Event('auth:expired'))
    }
  }
  return Promise.reject(error)
})

export default api
