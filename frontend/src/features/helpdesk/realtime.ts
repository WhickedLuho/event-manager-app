import { getEcho } from '@/shared/realtime/echo'
import type { ChatMessage, Conversation } from './types'

export interface ConversationListeners {
  onMessage: (message: ChatMessage) => void
  onUpdate: (conversation: Conversation) => void
  /**
   * Runs after every (re)subscription. Pusher subscribes again after a reconnect,
   * so this is where the messages missed while the socket was down are loaded.
   */
  onSubscribed: () => void
}

/** Listens to one conversation's private channel; returns the function that stops it. */
export function listenToConversation(id: number, listeners: ConversationListeners): () => void {
  const name = `conversation.${id}`

  getEcho()
    .private(name)
    .subscribed(listeners.onSubscribed)
    .listen('.message.created', (event: { message: ChatMessage }) =>
      listeners.onMessage(event.message),
    )
    .listen('.conversation.updated', (event: { conversation: Conversation }) =>
      listeners.onUpdate(event.conversation),
    )

  return () => getEcho().leave(name)
}

/** Agents only: status and assignment changes of every conversation. */
export function listenToAgentQueue(onUpdate: (conversation: Conversation) => void): () => void {
  const name = 'helpdesk.agents'

  getEcho()
    .private(name)
    .listen('.conversation.updated', (event: { conversation: Conversation }) =>
      onUpdate(event.conversation),
    )

  return () => getEcho().leave(name)
}
