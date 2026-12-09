import { describe, expect, it } from 'vitest'
import type { RouteLocationNormalized, RouteMeta } from 'vue-router'
import type { User } from '@/features/auth/types'
import { resolveAccess, safeRedirect } from '../guard'

const route = (fullPath: string, meta: RouteMeta = {}) =>
  ({ fullPath, meta }) as RouteLocationNormalized

const user = (overrides: Partial<User> = {}): User => ({
  id: 1,
  name: 'Demo',
  email: 'demo@example.test',
  role: 'user',
  must_change_password: false,
  mfa_enabled: false,
  ...overrides,
})

describe('resolveAccess', () => {
  it('sends guests to the login page and remembers the target', () => {
    expect(resolveAccess(route('/profile'), null)).toEqual({
      path: '/login',
      query: { redirect: '/profile' },
    })
    expect(resolveAccess(route('/events'), null)).toBe('/login')
  })

  it('lets guests open public pages', () => {
    expect(resolveAccess(route('/login', { public: true, guestOnly: true }), null)).toBe(true)
  })

  it('keeps signed-in users away from guest-only pages', () => {
    expect(resolveAccess(route('/login', { public: true, guestOnly: true }), user())).toBe(
      '/events',
    )
  })

  it('forces the initial password change before anything else', () => {
    const pending = user({ must_change_password: true })
    expect(resolveAccess(route('/events'), pending)).toBe('/change-password')
    expect(resolveAccess(route('/change-password', { passwordChange: true }), pending)).toBe(true)
  })

  it('closes the password change page once it is done', () => {
    expect(resolveAccess(route('/change-password', { passwordChange: true }), user())).toBe(
      '/events',
    )
  })

  it('opens the agent page only for agents', () => {
    const agentPage = route('/agent', { requiresAgent: true })
    expect(resolveAccess(agentPage, user())).toBe('/events')
    expect(resolveAccess(agentPage, user({ role: 'agent' }))).toBe(true)
  })
})

describe('safeRedirect', () => {
  it('accepts only same-app paths', () => {
    expect(safeRedirect('/profile')).toBe('/profile')
    expect(safeRedirect('//evil.example')).toBe('/events')
    expect(safeRedirect('https://evil.example')).toBe('/events')
    expect(safeRedirect(undefined)).toBe('/events')
  })
})
