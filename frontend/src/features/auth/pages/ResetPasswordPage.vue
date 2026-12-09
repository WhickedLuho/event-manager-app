<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { authApi } from '../api'
import PasswordRules from '../components/PasswordRules.vue'
import { fieldError, toApiError, type ApiError } from '@/shared/api/errors'

const route = useRoute()
const router = useRouter()

// The link in the reset email: /reset-password?token=…&email=…
const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''))
const email = computed(() => (typeof route.query.email === 'string' ? route.query.email : ''))

const password = ref('')
const passwordConfirmation = ref('')
const loading = ref(false)
const error = ref<ApiError | null>(null)

async function submit() {
  loading.value = true
  error.value = null
  try {
    await authApi.resetPassword({
      token: token.value,
      email: email.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    })
    await router.replace({ path: '/login', query: { reset: '1' } })
  } catch (e) {
    error.value = toApiError(e)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <v-card class="w-100" title="Reset password" :subtitle="email">
    <v-card-text>
      <v-alert v-if="!token || !email" type="error" variant="tonal" class="mb-4">
        This reset link is incomplete. Please request a new one.
      </v-alert>

      <template v-else>
        <v-alert
          v-if="error && (!error.errors || fieldError(error, 'email'))"
          type="error"
          variant="tonal"
          class="mb-4"
        >
          {{ fieldError(error, 'email') ?? error.message }}
        </v-alert>
        <v-form @submit.prevent="submit">
          <v-text-field
            v-model="password"
            label="New password"
            type="password"
            autocomplete="new-password"
            :error-messages="fieldError(error, 'password')"
            required
          />
          <v-text-field
            v-model="passwordConfirmation"
            label="Confirm new password"
            type="password"
            autocomplete="new-password"
            required
          />
          <PasswordRules />
          <v-btn type="submit" block color="primary" :loading="loading">Reset password</v-btn>
        </v-form>
      </template>

      <router-link to="/forgot-password" class="d-block mt-4">Request a new link</router-link>
    </v-card-text>
  </v-card>
</template>
