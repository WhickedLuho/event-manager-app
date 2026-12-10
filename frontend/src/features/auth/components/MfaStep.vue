<script setup lang="ts">
import { ref } from 'vue'
import { authApi } from '../api'
import type { SessionPayload } from '../types'
import { fieldError, toApiError, type ApiError } from '@/shared/api/errors'

const props = defineProps<{ mfaToken: string }>()
const emit = defineEmits<{
  verified: [payload: SessionPayload]
  /** Back to e-mail and password: cancelled, or the MFA token has expired. */
  restart: [message?: string]
}>()

const code = ref('')
const useRecoveryCode = ref(false)
const loading = ref(false)
const error = ref<ApiError | null>(null)

async function submit(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    emit('verified', await authApi.verifyMfa(props.mfaToken, code.value))
  } catch (e) {
    const apiError = toApiError(e)
    if (apiError.code === 'UNAUTHENTICATED') {
      emit('restart', 'The sign-in has expired. Please sign in again.')
      return
    }
    error.value = apiError
  } finally {
    loading.value = false
  }
}

function toggleRecoveryCode(): void {
  useRecoveryCode.value = !useRecoveryCode.value
  code.value = ''
  error.value = null
}
</script>

<template>
  <v-alert v-if="error && !error.errors" type="error" variant="tonal" class="mb-4">
    {{ error.message }}
  </v-alert>
  <p class="mb-4">
    {{
      useRecoveryCode
        ? 'Enter one of your recovery codes.'
        : 'Enter the 6-digit code from your authenticator app.'
    }}
  </p>

  <v-form data-test="mfa-form" @submit.prevent="submit">
    <v-text-field
      v-model="code"
      :label="useRecoveryCode ? 'Recovery code' : '6-digit code'"
      :inputmode="useRecoveryCode ? 'text' : 'numeric'"
      autocomplete="one-time-code"
      autofocus
      :error-messages="fieldError(error, 'code')"
      required
    />
    <v-btn type="submit" block color="primary" :loading="loading">Verify</v-btn>
  </v-form>

  <div class="d-flex justify-space-between mt-4">
    <a href="#" @click.prevent="toggleRecoveryCode">
      {{ useRecoveryCode ? 'Use the authenticator app' : 'Use a recovery code' }}
    </a>
    <a href="#" @click.prevent="emit('restart')">Back</a>
  </div>
</template>
