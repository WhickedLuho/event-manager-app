import { effectScope } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { ConversationListeners } from '../realtime'
import type { ChatMessage, Conversation } from '../types'
import { useConversationThread } from '../useConversationThread'

// The WebSocket layer is replaced: the test calls the listeners directly.
const channels = vi.hoisted(() => ({
  listeners: new Map<number, ConversationListeners>(),
  stopped: [] as number[],
}))
vi.mock('../realtime', () => ({
  listenToConversation: (id: number, listeners: ConversationListeners) => {
    channels.listeners.set(id, listeners)
    return () => channels.stopped.push(id)
  },
}))

function message(id: number, conversation_id = 1): ChatMessage {
  return {
    id,
    conversation_id,
    sender_type: 'user',
    sender_name: 'Demo User',
    body: `m${id}`,
    created_at: '2026-12-09T10:00:00Z',
  }
}

function conversation(id: number, messages: ChatMessage[] = []): Conversation {
  return {
    id,
    status: 'bot',
    agent: null,
    waiting_seconds: null,
    handed_over_at: null,
    closed_at: null,
    created_at: '2026-12-09T10:00:00Z',
    updated_at: '2026-12-09T10:00:00Z',
    messages,
  }
}

function setup(resync = vi.fn().mockResolvedValue({ messages: [] })) {
  const scope = effectScope()
  const thread = scope.run(() => useConversationThread(resync))!
  return { thread, resync, scope }
}

describe('useConversationThread', () => {
  beforeEach(() => {
    channels.listeners.clear()
    channels.stopped = []
  })

  it('shows the loaded messages and adds WebSocket messages without duplicates', () => {
    const { thread } = setup()
    thread.open(conversation(1, [message(1), message(2)]))

    const listeners = channels.listeners.get(1)!
    listeners.onMessage(message(2))
    listeners.onMessage(message(3))
    listeners.onMessage(message(9, 2)) // another conversation: ignored

    expect(thread.messages.value.map((m) => m.id)).toEqual([1, 2, 3])
  })

  it('loads the missed messages after the last known id on every subscription', async () => {
    const resync = vi.fn().mockResolvedValue({ messages: [message(3)] })
    const { thread } = setup(resync)
    thread.open(conversation(1, [message(1), message(2)]))

    channels.listeners.get(1)!.onSubscribed()
    await vi.waitFor(() => expect(thread.messages.value).toHaveLength(3))

    expect(resync).toHaveBeenCalledWith(expect.objectContaining({ id: 1 }), 2)
  })

  it('applies status updates of the open conversation only', () => {
    const { thread } = setup()
    thread.open(conversation(1))

    const listeners = channels.listeners.get(1)!
    listeners.onUpdate({ ...conversation(2), status: 'closed' })
    expect(thread.conversation.value?.status).toBe('bot')

    listeners.onUpdate({ ...conversation(1), status: 'waiting_for_agent' })
    expect(thread.conversation.value?.status).toBe('waiting_for_agent')
  })

  it('leaves the previous channel when another conversation opens and on dispose', () => {
    const { thread, scope } = setup()
    thread.open(conversation(1, [message(1)]))
    thread.open(conversation(2, [message(5, 2)]))

    expect(channels.stopped).toEqual([1])
    expect(thread.messages.value.map((m) => m.id)).toEqual([5])

    scope.stop()
    expect(channels.stopped).toEqual([1, 2])
    expect(thread.conversation.value).toBeNull()
  })
})
