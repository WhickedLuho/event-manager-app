import { http } from '@/shared/api/http'
import type { AgentListParams, ChatMessage, Conversation, ConversationPage } from './types'

/** The signed-in user's own chat. */
export const helpdeskApi = {
  /** The open conversation with its messages, or null when there is none. */
  async current(): Promise<Conversation | null> {
    return (await http.get<{ data: Conversation | null }>('/helpdesk/conversation')).data.data
  },

  /** Starts a new conversation when there is no open one. */
  async send(body: string): Promise<ChatMessage> {
    return (await http.post<{ data: ChatMessage }>('/helpdesk/messages', { body })).data.data
  },

  async messagesAfter(conversationId: number, afterId: number | null): Promise<ChatMessage[]> {
    const params = afterId === null ? {} : { after_id: afterId }
    const url = `/helpdesk/conversations/${conversationId}/messages`
    return (await http.get<{ data: ChatMessage[] }>(url, { params })).data.data
  },

  async handover(conversationId: number): Promise<Conversation> {
    const url = `/helpdesk/conversations/${conversationId}/handover`
    return (await http.post<{ data: Conversation }>(url)).data.data
  },

  async close(conversationId: number): Promise<Conversation> {
    const url = `/helpdesk/conversations/${conversationId}/close`
    return (await http.post<{ data: Conversation }>(url)).data.data
  },
}

/** Agent side: queue, history and the claimed chats. */
export const agentApi = {
  async list(params: AgentListParams): Promise<ConversationPage> {
    return (await http.get<ConversationPage>('/agent/conversations', { params })).data
  },

  async get(conversationId: number): Promise<Conversation> {
    const url = `/agent/conversations/${conversationId}`
    return (await http.get<{ data: Conversation }>(url)).data.data
  },

  async claim(conversationId: number): Promise<Conversation> {
    const url = `/agent/conversations/${conversationId}/claim`
    return (await http.post<{ data: Conversation }>(url)).data.data
  },

  async send(conversationId: number, body: string): Promise<ChatMessage> {
    const url = `/agent/conversations/${conversationId}/messages`
    return (await http.post<{ data: ChatMessage }>(url, { body })).data.data
  },

  async close(conversationId: number): Promise<Conversation> {
    const url = `/agent/conversations/${conversationId}/close`
    return (await http.post<{ data: Conversation }>(url)).data.data
  },
}
