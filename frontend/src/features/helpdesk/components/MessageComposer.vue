<script setup lang="ts">
import { computed, ref } from 'vue'

const MAX_LENGTH = 2000

defineProps<{ disabled?: boolean; loading?: boolean; placeholder?: string }>()
const emit = defineEmits<{ send: [body: string] }>()

const body = ref('')
const trimmed = computed(() => body.value.trim())
const valid = computed(() => trimmed.value.length > 0 && body.value.length <= MAX_LENGTH)

function submit(): void {
  if (!valid.value) return
  emit('send', trimmed.value)
  body.value = ''
}

// Enter sends, Shift+Enter starts a new line.
function onEnter(event: KeyboardEvent): void {
  if (event.shiftKey) return
  event.preventDefault()
  submit()
}
</script>

<template>
  <form class="d-flex align-end ga-2" @submit.prevent="submit">
    <v-textarea
      v-model="body"
      :placeholder="placeholder ?? 'Type a message…'"
      :disabled="disabled"
      :counter="MAX_LENGTH"
      :maxlength="MAX_LENGTH"
      rows="1"
      max-rows="5"
      auto-grow
      density="compact"
      variant="outlined"
      hide-details="auto"
      aria-label="Message"
      @keydown.enter="onEnter"
    />
    <v-btn
      type="submit"
      icon="mdi-send"
      color="primary"
      :disabled="disabled || !valid"
      :loading="loading"
      aria-label="Send message"
    />
  </form>
</template>
