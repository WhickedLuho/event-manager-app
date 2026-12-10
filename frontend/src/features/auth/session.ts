import { computed, reactive, readonly } from 'vue'
import { isAxiosError } from 'axios'
import { authApi } from './api'
import type { SessionPayload, User } from './types'

// Native Vue state: the access token lives only in memory, never in localStorage.
const state = reactive<{ user: User | null; accessToken: string | null }>({
  user: null,
  accessToken: null,
})

export const session = readonly(state)
export const isAuthenticated = computed(() => state.user !== null)
export const isAgent = computed(() => state.user?.role === 'agent')

export function startSession(payload: SessionPayload): void {
  state.accessToken = payload.access_token
  state.user = payload.user
}

/** After a profile change that returns the user without new tokens. */
export function updateUser(user: User): void {
  state.user = user
}

export function endSession(): void {
  state.accessToken = null
  state.user = null
}

let refreshing: Promise<boolean> | null = null

/**
 * One refresh at a time. Inside a tab a shared promise; across tabs the Web Locks API,
 * because two parallel refreshes with the same cookie look like token reuse to the
 * backend and revoke the whole session family.
 */
export function refreshSession(): Promise<boolean> {
  refreshing ??= withRefreshLock(async () => {
    try {
      startSession(await authApi.refresh())
      return true
    } catch (error) {
      // Only a rejected refresh token ends the session; a network or server error does not.
      if (isAxiosError(error) && error.response?.status === 401) {
        endSession()
      }
      return false
    }
  }).finally(() => {
    refreshing = null
  })

  return refreshing
}

function withRefreshLock<T>(task: () => Promise<T>): Promise<T> {
  if (typeof navigator !== 'undefined' && navigator.locks) {
    return navigator.locks.request('event-manager-refresh', task)
  }
  return task()
}

let restoring: Promise<void> | null = null

/** Silent refresh on app start: the HttpOnly cookie keeps the user signed in across reloads. */
export function restoreSession(): Promise<void> {
  restoring ??= refreshSession().then(() => undefined)
  return restoring
}

export async function logout(): Promise<void> {
  try {
    await authApi.logout()
  } catch {
    // The local session ends anyway; the refresh token expires on its own.
  } finally {
    endSession()
  }
}
