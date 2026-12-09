import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { AxiosAdapter, InternalAxiosRequestConfig } from 'axios'
import { configureAuth, http } from '../http'

// Fake transport: decides the status per request, so the interceptors run for real.
function respondWith(statusFor: (config: InternalAxiosRequestConfig) => number) {
  const seen: InternalAxiosRequestConfig[] = []
  const adapter: AxiosAdapter = async (config) => {
    seen.push(config)
    const status = statusFor(config)
    const response = { data: {}, status, statusText: '', headers: {}, config }
    if (status >= 400) {
      throw Object.assign(new Error(`HTTP ${status}`), { isAxiosError: true, config, response })
    }
    return response
  }
  http.defaults.adapter = adapter
  return seen
}

describe('http client auth', () => {
  let token: string | null
  const refresh = vi.fn<() => Promise<boolean>>()
  const onAuthFailure = vi.fn()

  beforeEach(() => {
    token = 'old-token'
    refresh.mockReset()
    onAuthFailure.mockReset()
    configureAuth({ getAccessToken: () => token, refresh, onAuthFailure })
  })

  afterEach(() => configureAuth(null))

  it('sends the access token as a bearer header', async () => {
    const seen = respondWith(() => 200)
    await http.get('/events')
    expect(seen[0]?.headers.Authorization).toBe('Bearer old-token')
  })

  it('refreshes once on 401 and repeats the request with the new token', async () => {
    const seen = respondWith((config) =>
      config.headers.Authorization === 'Bearer new-token' ? 200 : 401,
    )
    refresh.mockImplementation(async () => {
      token = 'new-token'
      return true
    })

    await expect(http.get('/events')).resolves.toMatchObject({ status: 200 })
    expect(refresh).toHaveBeenCalledTimes(1)
    expect(seen).toHaveLength(2)
  })

  it('ends the session when the refresh is rejected', async () => {
    respondWith(() => 401)
    refresh.mockImplementation(async () => {
      token = null
      return false
    })

    await expect(http.get('/events')).rejects.toThrow()
    expect(onAuthFailure).toHaveBeenCalledTimes(1)
  })

  it('keeps the session when the refresh fails for another reason', async () => {
    respondWith(() => 401)
    refresh.mockResolvedValue(false)

    await expect(http.get('/events')).rejects.toThrow()
    expect(onAuthFailure).not.toHaveBeenCalled()
  })

  it('does not loop when the repeated request is rejected again', async () => {
    const seen = respondWith(() => 401)
    refresh.mockResolvedValue(true)

    await expect(http.get('/events')).rejects.toThrow()
    expect(seen).toHaveLength(2)
    expect(refresh).toHaveBeenCalledTimes(1)
    expect(onAuthFailure).toHaveBeenCalledTimes(1)
  })

  it('never refreshes for public auth calls', async () => {
    respondWith(() => 401)
    await expect(http.post('/auth/login', {}, { skipAuthRefresh: true })).rejects.toThrow()
    expect(refresh).not.toHaveBeenCalled()
    expect(onAuthFailure).not.toHaveBeenCalled()
  })
})
