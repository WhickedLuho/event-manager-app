import { http } from '@/shared/api/http'
import type { LoginResponse, MessageResponse, SessionPayload, User } from './types'

const publicCall = { skipAuthRefresh: true }

export const authApi = {
  async login(email: string, password: string): Promise<LoginResponse> {
    return (await http.post<LoginResponse>('/auth/login', { email, password }, publicCall)).data
  },

  /** Second login step with a TOTP or recovery code. */
  async verifyMfa(mfaToken: string, code: string): Promise<SessionPayload> {
    const body = { mfa_token: mfaToken, code }
    return (await http.post<SessionPayload>('/auth/mfa/verify', body, publicCall)).data
  },

  async refresh(): Promise<SessionPayload> {
    return (await http.post<SessionPayload>('/auth/refresh', null, publicCall)).data
  },

  async logout(): Promise<void> {
    await http.post('/auth/logout')
  },

  async me(): Promise<User> {
    return (await http.get<{ data: User }>('/auth/me')).data.data
  },

  async changeInitialPassword(
    password: string,
    passwordConfirmation: string,
  ): Promise<SessionPayload> {
    const body = { password, password_confirmation: passwordConfirmation }
    return (await http.post<SessionPayload>('/auth/password/initial', body)).data
  },

  async changePassword(
    currentPassword: string,
    password: string,
    passwordConfirmation: string,
  ): Promise<SessionPayload> {
    const body = {
      current_password: currentPassword,
      password,
      password_confirmation: passwordConfirmation,
    }
    return (await http.put<SessionPayload>('/profile/password', body)).data
  },

  async forgotPassword(email: string): Promise<MessageResponse> {
    return (await http.post<MessageResponse>('/auth/password/forgot', { email }, publicCall)).data
  },

  async resetPassword(body: {
    token: string
    email: string
    password: string
    password_confirmation: string
  }): Promise<MessageResponse> {
    return (await http.post<MessageResponse>('/auth/password/reset', body, publicCall)).data
  },
}
