<script setup lang="ts">
import { ref, watch } from 'vue'
import { eventsApi } from '../api'
import { localInputToUtc } from '../dates'
import { fieldError, toApiError, type ApiError } from '@/shared/api/errors'

const open = defineModel<boolean>({ required: true })
const emit = defineEmits<{ created: [] }>()

const title = ref('')
const occurrence = ref('')
const description = ref('')
const saving = ref(false)
const error = ref<ApiError | null>(null)

// A fresh form every time the dialog opens.
watch(open, (isOpen) => {
  if (isOpen) {
    title.value = occurrence.value = description.value = ''
    error.value = null
  }
})

async function save() {
  saving.value = true
  error.value = null
  try {
    await eventsApi.create({
      title: title.value,
      occurrence: occurrence.value ? localInputToUtc(occurrence.value) : '',
      description: description.value || null,
    })
    open.value = false
    emit('created')
  } catch (e) {
    error.value = toApiError(e)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="560">
    <v-card title="New event">
      <v-form @submit.prevent="save">
        <v-card-text>
          <v-alert v-if="error && !error.errors" type="error" variant="tonal" class="mb-4">
            {{ error.message }}
          </v-alert>
          <v-text-field
            v-model="title"
            label="Title"
            maxlength="255"
            counter
            :error-messages="fieldError(error, 'title')"
            required
          />
          <v-text-field
            v-model="occurrence"
            label="Date and time"
            type="datetime-local"
            :error-messages="fieldError(error, 'occurrence')"
            required
          />
          <v-textarea
            v-model="description"
            label="Description (optional)"
            maxlength="5000"
            counter
            auto-grow
            rows="3"
            :error-messages="fieldError(error, 'description')"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="open = false">Cancel</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :loading="saving">Create</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
