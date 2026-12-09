import axios, { type AxiosError, type InternalAxiosRequestConfig } from 'axios'

declare module 'axios' {
  interface AxiosRequestConfig {
    /** Auth endpoints that must not trigger the refresh-and-retry flow (login, refresh, reset…). */
    skipAuthRefresh?: boolean
    /** Set after one retry, so a second 401 never loops. */
    _retried?: boolean
  }
}

export interface AuthHandlers {
  getAccessToken: () => string | null
  /** Resolves true when a new access token is available. */
  refresh: () => Promise<boolean>
  onAuthFailure: () => void
}

let auth: AuthHandlers | null = null

/** Wired once in main.ts, so this module does not depend on the session or the router. */
export function configureAuth(handlers: AuthHandlers | null): void {
  auth = handlers
}

// Single HTTP client for the whole app. Same origin as the SPA (nginx routes /api to Laravel),
// so the HttpOnly refresh cookie is sent automatically to /api/auth/*.
export const http = axios.create({
  baseURL: '/api',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

http.interceptors.request.use((config) => {
  const token = auth?.getAccessToken()
  if (token) {
    config.headers.set('Authorization', `Bearer ${token}`)
  }
  return config
})

http.interceptors.response.use(undefined, async (error: AxiosError) => {
  const config = error.config as InternalAxiosRequestConfig | undefined

  if (!auth || !config || error.response?.status !== 401 || config.skipAuthRefresh) {
    return Promise.reject(error)
  }

  // The access token expired (15 min): refresh once, then repeat the original request.
  if (!config._retried) {
    config._retried = true
    if (await auth.refresh()) {
      return http(config)
    }
    // A network or server error during refresh keeps the session; only a rejected refresh ends it.
    if (auth.getAccessToken() !== null) {
      return Promise.reject(error)
    }
  }

  auth.onAuthFailure()
  return Promise.reject(error)
})
