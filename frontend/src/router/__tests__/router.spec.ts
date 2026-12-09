import { describe, expect, it } from 'vitest'
import router from '@/router'

describe('router', () => {
  it('redirects the root path to the events page', async () => {
    await router.push('/')
    await router.isReady()

    expect(router.currentRoute.value.fullPath).toBe('/events')
  })

  it('serves the login page inside the auth layout', () => {
    expect(router.resolve('/login').matched).toHaveLength(2)
  })
})
