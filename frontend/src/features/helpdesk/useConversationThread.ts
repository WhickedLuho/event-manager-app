import { onScopeDispose, ref } from 'vue'
import { lastMessageId, mergeMessages } from './messages'
import { listenToConversation } from './realtime'
import type { ChatMessage, Conversation } from './types'

export interface ResyncResult {
  messages: ChatMessage[]
  /** Fresh conversation state, when the endpoint returns it. */
  conversation?: Conversation
}

/**
 * One open conversation kept in sync: the initial messages come from HTTP,
 * new ones over the WebSocket, and after every (re)subscription the gap is
 * loaded again with `resync`. Used by the user's chat panel and the agent page.
 */
export function useConversationThread(
  resync: (conversation: Conversation, afterId: number | null) => Promise<ResyncResult>,
) {
  const conversation = ref<Conversation | null>(null)
  const messages = ref<ChatMessage[]>([])
  let stopListening: (() => void) | null = null

  function addMessages(incoming: ChatMessage[]): void {
    const id = conversation.value?.id
    messages.value = mergeMessages(
      messages.value,
      incoming.filter((message) => message.conversation_id === id),
    )
  }

  function update(changed: Conversation): void {
    if (conversation.value?.id === changed.id) {
      conversation.value = { ...conversation.value, ...changed, messages: undefined }
    }
  }

  async function sync(): Promise<void> {
    const current = conversation.value
    if (!current) return
    try {
      const result = await resync(current, lastMessageId(messages.value))
      if (result.conversation) update(result.conversation)
      addMessages(result.messages)
    } catch {
      // The next (re)subscription or user action tries again.
    }
  }

  /** Shows a conversation (with its loaded messages) and starts listening to it. */
  function open(next: Conversation): void {
    if (conversation.value?.id !== next.id) {
      close()
      conversation.value = { ...next, messages: undefined }
      messages.value = []
      stopListening = listenToConversation(next.id, {
        onMessage: (message) => addMessages([message]),
        onUpdate: update,
        onSubscribed: () => void sync(),
      })
    } else {
      update(next)
    }
    addMessages(next.messages ?? [])
  }

  function close(): void {
    stopListening?.()
    stopListening = null
    conversation.value = null
    messages.value = []
  }

  onScopeDispose(close)

  return { conversation, messages, open, close, update, addMessages }
}
