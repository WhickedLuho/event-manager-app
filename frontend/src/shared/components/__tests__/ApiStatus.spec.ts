import { describe, expect, it, vi, beforeEach } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createVuetify } from 'vuetify'
import ApiStatus from '../ApiStatus.vue'
import { http } from '@/shared/api/http'

vi.mock('@/shared/api/http', () => ({ http: { get: vi.fn() } }))

const mountStatus = () => mount(ApiStatus, { global: { plugins: [createVuetify()] } })

describe('ApiStatus', () => {
  beforeEach(() => {
    vi.mocked(http.get).mockReset()
  })

  it('shows ok when the backend is healthy', async () => {
    vi.mocked(http.get).mockResolvedValue({ data: { status: 'ok' } })
    const wrapper = mountStatus()
    await flushPromises()
    expect(wrapper.text()).toContain('API: ok')
  })

  it('shows degraded when the backend answers with 503', async () => {
    vi.mocked(http.get).mockImplementation(() => Promise.reject({ response: { status: 503 } }))
    const wrapper = mountStatus()
    await flushPromises()
    expect(wrapper.text()).toContain('API: degraded')
  })

  it('shows unreachable when there is no response', async () => {
    vi.mocked(http.get).mockImplementation(() => Promise.reject(new Error('Network Error')))
    const wrapper = mountStatus()
    await flushPromises()
    expect(wrapper.text()).toContain('API: unreachable')
  })
})
