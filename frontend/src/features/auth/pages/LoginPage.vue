<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { authApi } from '../api'
import { startSession } from '../session'
import { homeFor, safeRedirect } from '@/router/guard'
import { fieldError, toApiError, type ApiError } from '@/shared/api/errors'
import ApiStatus from '@/shared/components/ApiStatus.vue'

const route = useRoute()
const router = useRouter()

const email = ref('')
const password = ref('')
const loading = ref(false)
const error = ref<ApiError | null>(null)

async function submit() {
  loading.value = true
  error.value = null
  try {
    const payload = await authApi.login(email.value, password.value)
    startSession(payload)
    const target = payload.user.must_change_password
      ? homeFor(payload.user)
      : safeRedirect(route.query.redirect)
    await router.replace(target)
  } catch (e) {
    error.value = toApiError(e)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <v-card class="w-100" title="Sign in">
    <v-card-text>
      <v-alert v-if="route.query.reset === '1'" type="success" variant="tonal" class="mb-4">
        Your password has been reset. Please sign in.
      </v-alert>
      <v-alert v-if="error && !error.errors" type="error" variant="tonal" class="mb-4">
        {{ error.message }}
      </v-alert>

      <v-form @submit.prevent="submit">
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
    </v-card-text>
  </v-card>
</template>
