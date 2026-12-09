import { isAxiosError } from 'axios'

/** The backend error format: {message, code, errors?} (D-45). */
export interface ApiError {
  message: string
  code?: string
  errors?: Record<string, string[]>
}

export function toApiError(error: unknown): ApiError {
  if (!isAxiosError(error)) {
    return { message: 'Something went wrong. Please try again.' }
  }

  if (!error.response) {
    return { message: 'The server is unreachable. Please try again.' }
  }

  if (error.response.status === 429) {
    const seconds = error.response.headers['retry-after']
    return {
      code: 'RATE_LIMITED',
      message: seconds
        ? `Too many attempts. Try again in ${seconds} seconds.`
        : 'Too many attempts. Please try again later.',
    }
  }

  const data = error.response.data as Partial<ApiError> | undefined
  return {
    message: data?.message ?? 'Something went wrong. Please try again.',
    code: data?.code,
    errors: data?.errors,
  }
}

/** First validation message of a field, for Vuetify's error-messages prop. */
export function fieldError(error: ApiError | null, field: string): string | undefined {
  return error?.errors?.[field]?.[0]
}
