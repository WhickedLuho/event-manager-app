<script setup lang="ts">
import { ref, watch } from 'vue'
import { eventsApi } from '../api'
import { formatDateTime } from '../dates'
import type { EventItem } from '../types'
import { fieldError, toApiError, type ApiError } from '@/shared/api/errors'

const props = defineProps<{ event: EventItem | null; editing: boolean }>()
const open = defineModel<boolean>({ required: true })
const emit = defineEmits<{ updated: [] }>()

const description = ref('')
const saving = ref(false)
const error = ref<ApiError | null>(null)

watch(open, (isOpen) => {
  if (isOpen) {
    description.value = props.event?.description ?? ''
    error.value = null
  }
})

async function save() {
  if (!props.event) return
  saving.value = true
  error.value = null
  try {
    await eventsApi.updateDescription(props.event.id, description.value || null)
    open.value = false
    emit('updated')
  } catch (e) {
    error.value = toApiError(e)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="560">
    <v-card v-if="event" :title="event.title" :subtitle="formatDateTime(event.occurrence)">
      <v-form @submit.prevent="save">
        <v-card-text>
          <v-alert v-if="error && !error.errors" type="error" variant="tonal" class="mb-4">
            {{ error.message }}
          </v-alert>

          <!-- Only the description is editable (K-07); title and time are read-only. -->
          <v-textarea
            v-if="editing"
            v-model="description"
            label="Description"
            maxlength="5000"
            counter
            auto-grow
            rows="4"
            :error-messages="fieldError(error, 'description')"
            autofocus
          />
          <p v-else class="text-pre-wrap">{{ event.description ?? 'No description.' }}</p>

          <p class="text-caption text-medium-emphasis mt-4">
            Created {{ formatDateTime(event.created_at) }} · Updated
            {{ formatDateTime(event.updated_at) }}
          </p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="open = false">{{ editing ? 'Cancel' : 'Close' }}</v-btn>
          <v-btn v-if="editing" type="submit" color="primary" variant="flat" :loading="saving">
            Save
          </v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
