import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createVuetify } from 'vuetify'
import MfaCard from '../components/MfaCard.vue'
import RecoveryCodesDialog from '../components/RecoveryCodesDialog.vue'
import { mfaApi } from '../api'
import { endSession, session, startSession } from '@/features/auth/session'
import type { User } from '@/features/auth/types'

vi.mock('../api', () => ({
  mfaApi: { setup: vi.fn(), confirm: vi.fn(), disable: vi.fn(), regenerateRecoveryCodes: vi.fn() },
}))

const user: User = {
  id: 1,
  name: 'Demo User',
  email: 'user@example.test',
  role: 'user',
  must_change_password: false,
  mfa_enabled: false,
}

function mountCard() {
  return mount(MfaCard, {
    global: {
      plugins: [createVuetify()],
      // Vuetify dialogs need browser APIs that jsdom lacks; their props are enough here.
      stubs: { RecoveryCodesDialog: true, MfaChallengeDialog: true },
    },
  })
}

describe('MfaCard', () => {
  beforeEach(() => {
    vi.mocked(mfaApi.setup).mockReset()
    vi.mocked(mfaApi.confirm).mockReset()
    startSession({ access_token: 'token', token_type: 'Bearer', expires_in: 900, user })
  })

  it('walks through setup, confirmation and the recovery codes', async () => {
    vi.mocked(mfaApi.setup).mockResolvedValue({
      secret: 'ABCDEF',
      qr_code: 'data:image/svg+xml;base64,',
    })
    vi.mocked(mfaApi.confirm).mockResolvedValue(['AAAAA-11111', 'BBBBB-22222'])
    const wrapper = mountCard()
    expect(wrapper.get('[data-test="mfa-status"]').text()).toBe('Off')

    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('ABCDEF')

    await wrapper.get('input').setValue('123456')
    await wrapper.get('[data-test="mfa-setup"]').trigger('submit')
    await flushPromises()

    expect(mfaApi.confirm).toHaveBeenCalledWith('123456')
    expect(session.user?.mfa_enabled).toBe(true)
    expect(wrapper.get('[data-test="mfa-status"]').text()).toBe('On')
    const dialog = wrapper.findComponent(RecoveryCodesDialog)
    expect(dialog.props('modelValue')).toBe(true)
    expect(dialog.props('codes')).toEqual(['AAAAA-11111', 'BBBBB-22222'])

    wrapper.unmount()
    endSession()
  })

  it('shows a wrong code next to the field', async () => {
    vi.mocked(mfaApi.setup).mockResolvedValue({
      secret: 'ABCDEF',
      qr_code: 'data:image/svg+xml;base64,',
    })
    vi.mocked(mfaApi.confirm).mockRejectedValue({
      isAxiosError: true,
      response: {
        status: 422,
        data: {
          message: 'The code is invalid.',
          code: 'VALIDATION_FAILED',
          errors: { code: ['The code is invalid.'] },
        },
      },
    })
    const wrapper = mountCard()

    await wrapper.get('button').trigger('click')
    await flushPromises()
    await wrapper.get('input').setValue('000000')
    await wrapper.get('[data-test="mfa-setup"]').trigger('submit')
    await flushPromises()

    expect(wrapper.text()).toContain('The code is invalid.')
    expect(session.user?.mfa_enabled).toBe(false)

    wrapper.unmount()
    endSession()
  })
})
