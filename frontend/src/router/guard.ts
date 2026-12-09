import type { RouteLocationNormalized, RouteLocationRaw } from 'vue-router'
import type { User } from '@/features/auth/types'

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in. */
    public?: boolean
    /** Public page that a signed-in user has no reason to see (login, password reset). */
    guestOnly?: boolean
    /** The forced initial password change page. */
    passwordChange?: boolean
    requiresAgent?: boolean
  }
}

export function homeFor(user: User): string {
  return user.must_change_password ? '/change-password' : '/events'
}

/** Only same-app paths, so the login page cannot be abused as an open redirect. */
export function safeRedirect(target: unknown): string {
  return typeof target === 'string' && target.startsWith('/') && !target.startsWith('//')
    ? target
    : '/events'
}

/** UX guard only: the backend enforces every rule again (S-30). */
export function resolveAccess(
  to: RouteLocationNormalized,
  user: User | null,
): true | RouteLocationRaw {
  if (to.meta.public) {
    return user && to.meta.guestOnly ? homeFor(user) : true
  }

  if (!user) {
    return to.fullPath === '/events'
      ? '/login'
      : { path: '/login', query: { redirect: to.fullPath } }
  }

  if (user.must_change_password) {
    return to.meta.passwordChange ? true : '/change-password'
  }

  if (to.meta.passwordChange || (to.meta.requiresAgent && user.role !== 'agent')) {
    return '/events'
  }

  return true
}
