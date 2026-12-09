<script setup lang="ts">
import { ref } from 'vue'
import { authApi } from '../api'
import { fieldError, toApiError, type ApiError } from '@/shared/api/errors'

const email = ref('')
const loading = ref(false)
const sentMessage = ref<string | null>(null)
const error = ref<ApiError | null>(null)

async function submit() {
  loading.value = true
  error.value = null
  try {
    sentMessage.value = (await authApi.forgotPassword(email.value)).message
  } catch (e) {
    error.value = toApiError(e)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <v-card class="w-100" title="Forgot password">
    <v-card-text>
      <v-alert v-if="sentMessage" type="success" variant="tonal" class="mb-4">
        {{ sentMessage }}
      </v-alert>

      <template v-else>
        <p class="mb-4">Enter your email address and we will send you a reset link.</p>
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
          <v-btn type="submit" block color="primary" :loading="loading">Send reset link</v-btn>
        </v-form>
      </template>

      <router-link to="/login" class="d-block mt-4">Back to sign in</router-link>
    </v-card-text>
  </v-card>
</template>
