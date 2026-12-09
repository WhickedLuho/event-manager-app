import { describe, expect, it, vi } from 'vitest'
import router from '@/router'

// No signed-in user: the silent refresh on start finds no session.
vi.mock('@/features/auth/session', () => ({
  restoreSession: vi.fn().mockResolvedValue(undefined),
  session: { user: null, accessToken: null },
}))

describe('router', () => {
  it('sends a guest from the root path to the login page', async () => {
    await router.push('/')
    await router.isReady()

    expect(router.currentRoute.value.path).toBe('/login')
  })

  it('serves the login page inside the auth layout', () => {
    expect(router.resolve('/login').matched).toHaveLength(2)
  })
})
