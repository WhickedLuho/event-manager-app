import type { AgentListParams, AgentQueueTab, ChatMessage, ConversationStatus } from './types'

/**
 * Adds messages without duplicates, ordered by id. A message can arrive twice:
 * in the HTTP response and over the WebSocket, or again after a resync.
 */
export function mergeMessages(current: ChatMessage[], incoming: ChatMessage[]): ChatMessage[] {
  const byId = new Map(current.map((message) => [message.id, message]))
  for (const message of incoming) {
    byId.set(message.id, message)
  }
  return [...byId.values()].sort((a, b) => a.id - b.id)
}

export function lastMessageId(messages: ChatMessage[]): number | null {
  return messages.length > 0 ? messages[messages.length - 1]!.id : null
}

/** The bot is working on an answer: the conversation is with the bot and the user spoke last. */
export function isAwaitingBot(status: ConversationStatus, messages: ChatMessage[]): boolean {
  return status === 'bot' && messages[messages.length - 1]?.sender_type === 'user'
}

export function agentListParams(tab: AgentQueueTab, page: number): AgentListParams {
  if (tab === 'waiting') return { page, status: 'waiting_for_agent' }
  if (tab === 'mine') return { page, mine: 1 }
  return { page }
}

export const statusLabels: Record<ConversationStatus, string> = {
  bot: 'Assistant',
  waiting_for_agent: 'Waiting for an agent',
  with_agent: 'With an agent',
  closed: 'Closed',
}

export const statusColors: Record<ConversationStatus, string> = {
  bot: 'info',
  waiting_for_agent: 'warning',
  with_agent: 'success',
  closed: 'grey',
}

export function senderLabel(message: ChatMessage): string {
  if (message.sender_type === 'bot') return 'Assistant'
  if (message.sender_type === 'system') return ''
  return message.sender_name ?? (message.sender_type === 'agent' ? 'Agent' : 'User')
}

/** "45 s", "3 min", "1 h 5 min" */
export function formatWaiting(seconds: number): string {
  if (seconds < 60) return `${seconds} s`
  const minutes = Math.floor(seconds / 60)
  if (minutes < 60) return `${minutes} min`
  return `${Math.floor(minutes / 60)} h ${minutes % 60} min`
}
