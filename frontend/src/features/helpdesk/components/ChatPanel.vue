<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { toApiError } from '@/shared/api/errors'
import { helpdeskApi } from '../api'
import { isAwaitingBot, statusColors, statusLabels } from '../messages'
import { useConversationThread } from '../useConversationThread'
import type { Conversation } from '../types'
import MessageComposer from './MessageComposer.vue'
import MessageList from './MessageList.vue'

const open = defineModel<boolean>({ required: true })

const {
  conversation,
  messages,
  open: show,
  update,
  addMessages,
} = useConversationThread(async (current, afterId) => ({
  messages: await helpdeskApi.messagesAfter(current.id, afterId),
}))

const loaded = ref(false)
const loading = ref(false)
const sending = ref(false)
const acting = ref(false)
const closeConfirm = ref(false)
const error = ref<string | null>(null)

const status = computed(() => conversation.value?.status ?? null)
const isOpen = computed(() => status.value !== null && status.value !== 'closed')
const typing = computed(() => status.value !== null && isAwaitingBot(status.value, messages.value))

// The conversation is loaded the first time the panel opens; after that the WebSocket keeps it fresh.
watch(open, (value) => {
  if (value && !loaded.value) void load()
})

async function load(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    const current = await helpdeskApi.current()
    if (current) show(current)
    loaded.value = true
  } catch (e) {
    error.value = toApiError(e).message
  } finally {
    loading.value = false
  }
}

async function send(body: string): Promise<void> {
  sending.value = true
  error.value = null
  try {
    const message = await helpdeskApi.send(body)
    if (isOpen.value && message.conversation_id === conversation.value?.id) {
      addMessages([message])
    } else {
      // The first message, or the first one after a close, starts a new conversation.
      await load()
    }
  } catch (e) {
    error.value = toApiError(e).message
  } finally {
    sending.value = false
  }
}

async function run(action: (id: number) => Promise<Conversation>): Promise<void> {
  if (!conversation.value) return
  acting.value = true
  error.value = null
  try {
    update(await action(conversation.value.id))
  } catch (e) {
    error.value = toApiError(e).message
  } finally {
    acting.value = false
  }
}

function requestAgent(): void {
  void run(helpdeskApi.handover)
}

async function endChat(): Promise<void> {
  await run(helpdeskApi.close)
  closeConfirm.value = false
}
</script>

<template>
  <v-navigation-drawer v-model="open" location="end" temporary width="400">
    <div class="chat d-flex flex-column">
      <v-toolbar density="compact" color="primary">
        <v-toolbar-title>Help</v-toolbar-title>
        <v-chip
          v-if="status"
          size="small"
          :color="statusColors[status]"
          variant="flat"
          class="mr-2"
          data-test="chat-status"
        >
          {{ statusLabels[status] }}
        </v-chip>
        <v-btn icon="mdi-close" aria-label="Close chat panel" @click="open = false" />
      </v-toolbar>

      <v-progress-linear v-if="loading" indeterminate />
      <v-alert v-if="error" type="error" density="compact" class="ma-2" closable>
        {{ error }}
      </v-alert>

      <MessageList
        v-if="messages.length > 0"
        class="flex-grow-1"
        :messages="messages"
        own-sender="user"
        :typing="typing"
      />
      <div v-else class="flex-grow-1 pa-4 text-body-2 text-medium-emphasis">
        Ask anything about Event Manager. The assistant answers first, and you can ask for a person
        at any time.
      </div>

      <div class="pa-3 border-t">
        <div v-if="isOpen" class="d-flex ga-2 mb-2">
          <v-btn
            v-if="status === 'bot'"
            size="small"
            variant="tonal"
            prepend-icon="mdi-account-voice"
            :loading="acting"
            @click="requestAgent"
          >
            Talk to a person
          </v-btn>
          <v-spacer />
          <v-btn
            size="small"
            variant="tonal"
            color="error"
            prepend-icon="mdi-close-circle-outline"
            :disabled="acting"
            @click="closeConfirm = true"
          >
            End chat
          </v-btn>
        </div>
        <p v-if="status === 'closed'" class="text-caption text-medium-emphasis mb-2">
          This conversation is closed. A new message starts a new one.
        </p>
        <MessageComposer :loading="sending" :disabled="loading" @send="send" />
      </div>
    </div>
  </v-navigation-drawer>

  <ConfirmDialog
    v-model="closeConfirm"
    title="End this chat?"
    text="The conversation will be closed. You can start a new one any time."
    confirm-label="End chat"
    :loading="acting"
    @confirm="endChat"
  />
</template>

<style scoped>
.chat {
  height: 100%;
}

.chat > .flex-grow-1 {
  min-height: 0;
}
</style>
