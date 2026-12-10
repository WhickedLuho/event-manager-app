import { http } from '@/shared/api/http'
import type { SessionPayload } from '@/features/auth/types'

export interface MfaSetup {
  secret: string
  /** SVG data URI, ready for an <img> src. */
  qr_code: string
}

interface RecoveryCodes {
  recovery_codes: string[]
}

export const mfaApi = {
  async setup(): Promise<MfaSetup> {
    return (await http.post<MfaSetup>('/profile/mfa/setup')).data
  },

  async confirm(code: string): Promise<string[]> {
    return (await http.post<RecoveryCodes>('/profile/mfa/confirm', { code })).data.recovery_codes
  },

  /** Ends every other session; the response carries fresh tokens for this one. */
  async disable(currentPassword: string, code: string): Promise<SessionPayload> {
    const body = { current_password: currentPassword, code }
    return (await http.post<SessionPayload>('/profile/mfa/disable', body)).data
  },

  async regenerateRecoveryCodes(currentPassword: string, code: string): Promise<string[]> {
    const body = { current_password: currentPassword, code }
    return (await http.post<RecoveryCodes>('/profile/mfa/recovery-codes', body)).data.recovery_codes
  },
}
