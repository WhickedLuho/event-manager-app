<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { authApi } from '../api'
import { startSession } from '../session'
import type { SessionPayload } from '../types'
import MfaStep from '../components/MfaStep.vue'
import { homeFor, safeRedirect } from '@/router/guard'
import { fieldError, toApiError, type ApiError } from '@/shared/api/errors'
import ApiStatus from '@/shared/components/ApiStatus.vue'

const route = useRoute()
const router = useRouter()

const email = ref('')
const password = ref('')
const loading = ref(false)
const error = ref<ApiError | null>(null)
const notice = ref<string | null>(null)
// Kept only in memory: a page reload starts the sign-in again.
const mfaToken = ref<string | null>(null)

async function submit() {
  loading.value = true
  error.value = null
  notice.value = null
  try {
    const response = await authApi.login(email.value, password.value)
    if ('mfa_required' in response) {
      mfaToken.value = response.mfa_token
    } else {
      await finish(response)
    }
  } catch (e) {
    error.value = toApiError(e)
  } finally {
    loading.value = false
  }
}

async function finish(payload: SessionPayload) {
  startSession(payload)
  const target = payload.user.must_change_password
    ? homeFor(payload.user)
    : safeRedirect(route.query.redirect)
  await router.replace(target)
}

function restart(message?: string) {
  mfaToken.value = null
  password.value = ''
  notice.value = message ?? null
}
</script>

<template>
  <v-card class="w-100" :title="mfaToken ? 'Two-factor authentication' : 'Sign in'">
    <v-card-text>
      <MfaStep v-if="mfaToken" :mfa-token="mfaToken" @verified="finish" @restart="restart" />

      <template v-else>
        <v-alert v-if="route.query.reset === '1'" type="success" variant="tonal" class="mb-4">
          Your password has been reset. Please sign in.
        </v-alert>
        <v-alert v-if="notice" type="info" variant="tonal" class="mb-4">{{ notice }}</v-alert>
        <v-alert v-if="error && !error.errors" type="error" variant="tonal" class="mb-4">
          {{ error.message }}
        </v-alert>

        <v-form data-test="login-form" @submit.prevent="submit">
          <v-text-field
            v-model="email"
            label="Email"
            type="email"
            autocomplete="username"
            :error-messages="fieldError(error, 'email')"
            required
          />
          <v-text-field
            v-model="password"
            label="Password"
            type="password"
            autocomplete="current-password"
            :error-messages="fieldError(error, 'password')"
            required
          />
          <v-btn type="submit" block color="primary" :loading="loading">Sign in</v-btn>
        </v-form>

        <div class="d-flex justify-space-between align-center mt-4">
          <router-link to="/forgot-password">Forgot password?</router-link>
          <ApiStatus />
        </div>
      </template>
    </v-card-text>
  </v-card>
</template>
