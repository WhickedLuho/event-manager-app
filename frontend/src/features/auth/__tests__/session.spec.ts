import { beforeEach, describe, expect, it, vi } from 'vitest'
import { authApi } from '../api'
import { endSession, isAgent, refreshSession, session, startSession } from '../session'
import type { SessionPayload } from '../types'

vi.mock('../api', () => ({ authApi: { refresh: vi.fn(), logout: vi.fn() } }))

const payload = (role: 'user' | 'agent' = 'user'): SessionPayload => ({
  access_token: 'token',
  token_type: 'Bearer',
  expires_in: 900,
  user: {
    id: 1,
    name: 'Demo',
    email: 'demo@example.test',
    role,
    must_change_password: false,
    mfa_enabled: false,
  },
})

describe('session', () => {
  beforeEach(() => {
    endSession()
    vi.mocked(authApi.refresh).mockReset()
  })

  it('keeps the user and token in memory', () => {
    startSession(payload('agent'))
    expect(session.accessToken).toBe('token')
    expect(isAgent.value).toBe(true)
  })

  it('runs only one refresh for parallel callers', async () => {
    vi.mocked(authApi.refresh).mockResolvedValue(payload())
    const results = await Promise.all([refreshSession(), refreshSession(), refreshSession()])
    expect(results).toEqual([true, true, true])
    expect(authApi.refresh).toHaveBeenCalledTimes(1)
  })

  it('ends the session when the refresh token is rejected', async () => {
    startSession(payload())
    vi.mocked(authApi.refresh).mockRejectedValue({ isAxiosError: true, response: { status: 401 } })
    await expect(refreshSession()).resolves.toBe(false)
    expect(session.user).toBeNull()
  })

  it('keeps the session on a network error', async () => {
    startSession(payload())
    vi.mocked(authApi.refresh).mockRejectedValue(new Error('Network Error'))
    await expect(refreshSession()).resolves.toBe(false)
    expect(session.user).not.toBeNull()
  })
})
