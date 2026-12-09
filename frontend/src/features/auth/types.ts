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

export interface MessageResponse {
  message: string
}
