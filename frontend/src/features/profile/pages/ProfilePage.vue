<script setup lang="ts">
import { ref } from 'vue'
import { authApi } from '@/features/auth/api'
import { session, startSession } from '@/features/auth/session'
import PasswordRules from '@/features/auth/components/PasswordRules.vue'
import { fieldError, toApiError, type ApiError } from '@/shared/api/errors'

const currentPassword = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const loading = ref(false)
const saved = ref(false)
const error = ref<ApiError | null>(null)

async function submit() {
  loading.value = true
  error.value = null
  saved.value = false
  try {
    // The backend ends every other session and returns fresh tokens for this one.
    startSession(
      await authApi.changePassword(
        currentPassword.value,
        password.value,
        passwordConfirmation.value,
      ),
    )
    currentPassword.value = password.value = passwordConfirmation.value = ''
    saved.value = true
  } catch (e) {
    error.value = toApiError(e)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <v-row>
    <v-col cols="12" md="5">
      <v-card title="Profile" variant="outlined">
        <v-list density="compact">
          <v-list-item title="Name" :subtitle="session.user?.name" />
          <v-list-item title="Email" :subtitle="session.user?.email" />
          <v-list-item title="Role" :subtitle="session.user?.role" />
        </v-list>
      </v-card>
      <v-card
        title="Two-factor authentication"
        subtitle="Implemented in step 7"
        variant="outlined"
        class="mt-4"
      />
    </v-col>

    <v-col cols="12" md="7">
      <v-card title="Change password" variant="outlined">
        <v-card-text>
          <v-alert v-if="saved" type="success" variant="tonal" class="mb-4">
            Password changed. Other sessions have been signed out.
          </v-alert>
          <v-alert v-if="error && !error.errors" type="error" variant="tonal" class="mb-4">
            {{ error.message }}
          </v-alert>
          <v-form @submit.prevent="submit">
            <v-text-field
              v-model="currentPassword"
              label="Current password"
              type="password"
              autocomplete="current-password"
              :error-messages="fieldError(error, 'current_password')"
              required
            />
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
            <v-btn type="submit" color="primary" :loading="loading">Change password</v-btn>
          </v-form>
        </v-card-text>
      </v-card>
    </v-col>
  </v-row>
</template>
