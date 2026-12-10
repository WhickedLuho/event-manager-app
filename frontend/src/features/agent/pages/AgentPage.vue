<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { session } from '@/features/auth/session'
import { startCall, voiceCall } from '@/features/call/voiceCall'
import { agentApi } from '@/features/helpdesk/api'
import MessageComposer from '@/features/helpdesk/components/MessageComposer.vue'
import MessageList from '@/features/helpdesk/components/MessageList.vue'
import { agentListParams, statusColors, statusLabels } from '@/features/helpdesk/messages'
import { listenToAgentQueue } from '@/features/helpdesk/realtime'
import type { AgentQueueTab, Conversation, ConversationPage } from '@/features/helpdesk/types'
import { useConversationThread } from '@/features/helpdesk/useConversationThread'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { toApiError } from '@/shared/api/errors'
import ConversationQueue from '../components/ConversationQueue.vue'

const tab = ref<AgentQueueTab>('waiting')
const page = ref(1)
const list = ref<ConversationPage | null>(null)
const listLoading = ref(false)
const selectedId = ref<number | null>(null)
const detailLoading = ref(false)
const sending = ref(false)
const acting = ref(false)
const closeConfirm = ref(false)
const error = ref<string | null>(null)

// The agent endpoint returns the whole conversation, so a resync reloads it (status included).
const { conversation, messages, open, update, addMessages } = useConversationThread(
  async (current) => {
    const fresh = await agentApi.get(current.id)
    return { conversation: fresh, messages: fresh.messages ?? [] }
  },
)

const isMine = computed(() => conversation.value?.agent?.id === session.user?.id)
const canReply = computed(() => conversation.value?.status === 'with_agent' && isMine.value)

async function loadList(): Promise<void> {
  listLoading.value = true
  try {
    list.value = await agentApi.list(agentListParams(tab.value, page.value))
  } catch (e) {
    error.value = toApiError(e).message
  } finally {
    listLoading.value = false
  }
}

watch(tab, () => {
  if (page.value === 1) void loadList()
  else page.value = 1
})
watch(page, () => void loadList())

// Status changes arrive in bursts (claim + system message); one reload is enough.
let reloadTimer: ReturnType<typeof setTimeout> | undefined
function scheduleReload(): void {
  clearTimeout(reloadTimer)
  reloadTimer = setTimeout(() => void loadList(), 300)
}

let stopQueue: (() => void) | null = null
onMounted(() => {
  void loadList()
  stopQueue = listenToAgentQueue(scheduleReload)
})
onUnmounted(() => {
  clearTimeout(reloadTimer)
  stopQueue?.()
})

async function select(id: number): Promise<void> {
  selectedId.value = id
  detailLoading.value = true
  error.value = null
  try {
    open(await agentApi.get(id))
  } catch (e) {
    error.value = toApiError(e).message
  } finally {
    detailLoading.value = false
  }
}

async function run(action: (id: number) => Promise<Conversation>): Promise<void> {
  if (!conversation.value) return
  acting.value = true
  error.value = null
  try {
    update(await action(conversation.value.id))
    scheduleReload()
  } catch (e) {
    // E.g. another agent claimed it first (409): show the message and the current state.
    error.value = toApiError(e).message
    await select(conversation.value.id)
  } finally {
    acting.value = false
  }
}

function claim(): void {
  void run(agentApi.claim)
}

async function closeConversation(): Promise<void> {
  await run(agentApi.close)
  closeConfirm.value = false
}

async function send(body: string): Promise<void> {
  if (!conversation.value) return
  sending.value = true
  error.value = null
  try {
    addMessages([await agentApi.send(conversation.value.id, body)])
  } catch (e) {
    error.value = toApiError(e).message
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <h1 class="text-h5 mb-4">Helpdesk</h1>

  <v-alert
    v-if="error"
    type="error"
    density="compact"
    class="mb-4"
    closable
    @click:close="error = null"
  >
    {{ error }}
  </v-alert>

  <v-row>
    <v-col cols="12" md="4">
      <ConversationQueue
        v-model:tab="tab"
        v-model:page="page"
        :list="list"
        :loading="listLoading"
        :selected-id="selectedId"
        @select="select"
      />
    </v-col>

    <v-col cols="12" md="8">
      <v-card v-if="conversation" variant="outlined" class="d-flex flex-column">
        <v-card-item>
          <v-card-title>{{
            conversation.user?.name ?? `Conversation #${conversation.id}`
          }}</v-card-title>
          <v-card-subtitle>
            <v-chip size="x-small" :color="statusColors[conversation.status]" variant="flat">
              {{ statusLabels[conversation.status] }}
            </v-chip>
            <span v-if="conversation.agent" class="ml-2">Agent: {{ conversation.agent.name }}</span>
          </v-card-subtitle>
        </v-card-item>
        <v-progress-linear v-if="detailLoading" indeterminate />

        <MessageList class="conversation" :messages="messages" own-sender="agent" />

        <v-card-actions class="flex-column align-stretch border-t">
          <div v-if="conversation.status === 'waiting_for_agent'" class="d-flex">
            <v-btn color="primary" variant="flat" :loading="acting" @click="claim">
              Claim conversation
            </v-btn>
          </div>
          <template v-else-if="canReply">
            <MessageComposer :loading="sending" placeholder="Reply to the user…" @send="send" />
            <div class="d-flex mt-2">
              <v-btn
                color="success"
                variant="tonal"
                prepend-icon="mdi-phone"
                :loading="voiceCall.busy"
                :disabled="voiceCall.phase !== 'idle'"
                data-test="call-customer"
                @click="startCall(conversation.id)"
              >
                Call customer
              </v-btn>
              <v-spacer />
              <v-btn variant="text" :disabled="acting" @click="closeConfirm = true">
                Close conversation
              </v-btn>
            </div>
          </template>
          <p v-else class="text-caption text-medium-emphasis px-2">
            <template v-if="conversation.status === 'bot'">
              The assistant is handling this conversation. Read-only.
            </template>
            <template v-else-if="conversation.status === 'with_agent'">
              Another agent is handling this conversation. Read-only.
            </template>
            <template v-else>This conversation is closed.</template>
          </p>
        </v-card-actions>
      </v-card>

      <v-card v-else variant="outlined">
        <v-card-text class="text-medium-emphasis">
          Select a conversation from the list.
        </v-card-text>
      </v-card>
    </v-col>
  </v-row>

  <ConfirmDialog
    v-model="closeConfirm"
    title="Close this conversation?"
    text="The user can start a new conversation afterwards."
    confirm-label="Close"
    :loading="acting"
    @confirm="closeConversation"
  />
</template>

<style scoped>
.conversation {
  height: 55vh;
}
</style>
