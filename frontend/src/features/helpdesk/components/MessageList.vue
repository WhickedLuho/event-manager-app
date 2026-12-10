<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import { formatDateTime } from '@/features/events/dates'
import { senderLabel } from '../messages'
import type { ChatMessage, SenderType } from '../types'

const props = defineProps<{
  messages: ChatMessage[]
  /** Messages of this sender are the viewer's own and sit on the right. */
  ownSender: SenderType
  typing?: boolean
}>()

const list = ref<HTMLElement | null>(null)

// Keep the newest message in view.
watch(
  () => [props.messages.length, props.typing],
  async () => {
    await nextTick()
    if (list.value) list.value.scrollTop = list.value.scrollHeight
  },
  { immediate: true },
)
</script>

<template>
  <div ref="list" class="message-list pa-3" aria-live="polite">
    <template v-for="message in messages" :key="message.id">
      <div
        v-if="message.sender_type === 'system'"
        class="text-center text-caption text-medium-emphasis my-2"
      >
        {{ message.body }}
      </div>
      <div
        v-else
        class="d-flex flex-column my-2"
        :class="message.sender_type === ownSender ? 'align-end' : 'align-start'"
      >
        <span class="text-caption text-medium-emphasis mb-1">
          {{ senderLabel(message) }} · {{ formatDateTime(message.created_at) }}
        </span>
        <div
          class="bubble pa-2 rounded-lg"
          :class="message.sender_type === ownSender ? 'bg-primary' : 'bg-grey-lighten-3'"
        >
          {{ message.body }}
        </div>
      </div>
    </template>

    <div v-if="typing" class="text-caption text-medium-emphasis my-2">The assistant is typing…</div>
  </div>
</template>

<style scoped>
.message-list {
  overflow-y: auto;
}

.bubble {
  max-width: 85%;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
