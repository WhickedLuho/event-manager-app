export type Role = 'user' | 'agent'

export interface User {
  id: number
  name: string
  email: string
  role: Role
  must_change_password: boolean
  mfa_enabled: boolean
}

/** Login, refresh and password change responses. The refresh token is only in the HttpOnly cookie. */
export interface SessionPayload {
  access_token: string
  token_type: 'Bearer'
  expires_in: number
  user: User
}

/** Login answer when the account has MFA on: a short-lived token for the second step only. */
export interface MfaChallenge {
  mfa_required: true
  mfa_token: string
}

export type LoginResponse = SessionPayload | MfaChallenge

export interface MessageResponse {
  message: string
}
