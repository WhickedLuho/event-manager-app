<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { authApi } from '../api'
import { logout, session, startSession } from '../session'
import PasswordRules from '../components/PasswordRules.vue'
import { fieldError, toApiError, type ApiError } from '@/shared/api/errors'

const router = useRouter()

const password = ref('')
const passwordConfirmation = ref('')
const loading = ref(false)
const error = ref<ApiError | null>(null)

async function submit() {
  loading.value = true
  error.value = null
  try {
    startSession(await authApi.changeInitialPassword(password.value, passwordConfirmation.value))
    await router.replace('/events')
  } catch (e) {
    error.value = toApiError(e)
  } finally {
    loading.value = false
  }
}

async function signOut() {
  await logout()
  await router.replace('/login')
}
</script>

<template>
  <v-card class="w-100" title="Set your password" :subtitle="session.user?.email">
    <v-card-text>
      <p class="mb-4">Your account uses an initial password. Choose a new one to continue.</p>
      <v-alert v-if="error && !error.errors" type="error" variant="tonal" class="mb-4">
        {{ error.message }}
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
        <v-btn type="submit" block color="primary" :loading="loading">Save password</v-btn>
      </v-form>

      <v-btn variant="text" class="mt-2" block @click="signOut">Sign out</v-btn>
    </v-card-text>
  </v-card>
</template>
