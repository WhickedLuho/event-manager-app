import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createVuetify } from 'vuetify'
import MfaStep from '../components/MfaStep.vue'
import { authApi } from '../api'
import type { SessionPayload } from '../types'

vi.mock('../api', () => ({ authApi: { verifyMfa: vi.fn() } }))

const httpError = (status: number, data: object) => ({
  isAxiosError: true,
  response: { status, data },
})

async function submitCode(code: string) {
  const wrapper = mount(MfaStep, {
    props: { mfaToken: 'mfa-token' },
    global: { plugins: [createVuetify()] },
  })
  await wrapper.get('input').setValue(code)
  await wrapper.get('[data-test="mfa-form"]').trigger('submit')
  await flushPromises()
  return wrapper
}

describe('MfaStep', () => {
  beforeEach(() => {
    vi.mocked(authApi.verifyMfa).mockReset()
  })

  it('emits the session after a valid code', async () => {
    const payload = { access_token: 'token' } as SessionPayload
    vi.mocked(authApi.verifyMfa).mockResolvedValue(payload)

    const wrapper = await submitCode('123456')

    expect(authApi.verifyMfa).toHaveBeenCalledWith('mfa-token', '123456')
    expect(wrapper.emitted('verified')).toEqual([[payload]])
  })

  it('shows a wrong code next to the field', async () => {
    vi.mocked(authApi.verifyMfa).mockRejectedValue(
      httpError(422, { message: 'Invalid.', errors: { code: ['The code is invalid.'] } }),
    )

    const wrapper = await submitCode('000000')

    expect(wrapper.text()).toContain('The code is invalid.')
    expect(wrapper.emitted('verified')).toBeUndefined()
  })

  it('starts the sign-in again when the MFA token has expired', async () => {
    vi.mocked(authApi.verifyMfa).mockRejectedValue(
      httpError(401, { message: 'Unauthenticated.', code: 'UNAUTHENTICATED' }),
    )

    const wrapper = await submitCode('123456')

    expect(wrapper.emitted('restart')?.[0]?.[0]).toContain('expired')
  })
})
