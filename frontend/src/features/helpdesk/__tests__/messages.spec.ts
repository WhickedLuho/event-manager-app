import { describe, expect, it } from 'vitest'
import {
  agentListParams,
  formatWaiting,
  isAwaitingBot,
  lastMessageId,
  mergeMessages,
  senderLabel,
} from '../messages'
import type { ChatMessage, SenderType } from '../types'

function message(id: number, sender_type: SenderType = 'user', body = `m${id}`): ChatMessage {
  return {
    id,
    conversation_id: 1,
    sender_type,
    sender_name: sender_type === 'user' ? 'Demo User' : null,
    body,
    created_at: '2026-12-09T10:00:00Z',
  }
}

describe('mergeMessages', () => {
  it('drops duplicates and keeps the id order', () => {
    const merged = mergeMessages([message(1), message(3)], [message(3), message(2), message(4)])
    expect(merged.map((m) => m.id)).toEqual([1, 2, 3, 4])
  })

  it('keeps the newer copy of a message', () => {
    const merged = mergeMessages([message(1, 'user', 'old')], [message(1, 'user', 'new')])
    expect(merged).toHaveLength(1)
    expect(merged[0]?.body).toBe('new')
  })
})

describe('lastMessageId', () => {
  it('returns null for an empty list', () => {
    expect(lastMessageId([])).toBeNull()
    expect(lastMessageId([message(1), message(7)])).toBe(7)
  })
})

describe('isAwaitingBot', () => {
  it('is true only while the bot owes an answer', () => {
    expect(isAwaitingBot('bot', [message(1, 'user')])).toBe(true)
    expect(isAwaitingBot('bot', [message(1, 'user'), message(2, 'bot')])).toBe(false)
    expect(isAwaitingBot('waiting_for_agent', [message(1, 'user')])).toBe(false)
    expect(isAwaitingBot('bot', [])).toBe(false)
  })
})

describe('agentListParams', () => {
  it('maps the queue tabs to API filters', () => {
    expect(agentListParams('waiting', 1)).toEqual({ page: 1, status: 'waiting_for_agent' })
    expect(agentListParams('mine', 2)).toEqual({ page: 2, mine: 1 })
    expect(agentListParams('all', 3)).toEqual({ page: 3 })
  })
})

describe('display helpers', () => {
  it('labels senders', () => {
    expect(senderLabel(message(1, 'bot'))).toBe('Assistant')
    expect(senderLabel(message(1, 'user'))).toBe('Demo User')
    expect(senderLabel(message(1, 'agent'))).toBe('Agent')
    expect(senderLabel(message(1, 'system'))).toBe('')
  })

  it('formats waiting times', () => {
    expect(formatWaiting(45)).toBe('45 s')
    expect(formatWaiting(180)).toBe('3 min')
    expect(formatWaiting(3900)).toBe('1 h 5 min')
  })
})
