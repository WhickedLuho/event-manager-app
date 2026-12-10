<script setup lang="ts">
import { ref, watch } from 'vue'
import { fieldError, toApiError, type ApiError } from '@/shared/api/errors'

const props = defineProps<{
  title: string
  confirmLabel: string
  /** Receives the password and code; a rejected promise shows its error in the dialog. */
  action: (currentPassword: string, code: string) => Promise<void>
}>()
const open = defineModel<boolean>({ required: true })

const currentPassword = ref('')
const code = ref('')
const loading = ref(false)
const error = ref<ApiError | null>(null)

watch(open, (value) => {
  if (value) {
    currentPassword.value = code.value = ''
    error.value = null
  }
})

async function submit(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    await props.action(currentPassword.value, code.value)
    open.value = false
  } catch (e) {
    error.value = toApiError(e)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="420">
    <v-card :title="title">
      <v-form @submit.prevent="submit">
        <v-card-text>
          <v-alert v-if="error && !error.errors" type="error" variant="tonal" class="mb-4">
            {{ error.message }}
          </v-alert>
          <v-text-field
            v-model="currentPassword"
            label="Current password"
            type="password"
            autocomplete="current-password"
            :error-messages="fieldError(error, 'current_password')"
            required
          />
          <v-text-field
            v-model="code"
            label="Authentication or recovery code"
            autocomplete="one-time-code"
            :error-messages="fieldError(error, 'code')"
            required
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="open = false">Cancel</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :loading="loading">
            {{ confirmLabel }}
          </v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
