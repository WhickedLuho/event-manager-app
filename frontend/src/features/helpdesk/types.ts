export type ConversationStatus = 'bot' | 'waiting_for_agent' | 'with_agent' | 'closed'
export type SenderType = 'user' | 'bot' | 'agent' | 'system'

export interface PersonRef {
  id: number
  name: string
}

export interface ChatMessage {
  id: number
  conversation_id: number
  sender_type: SenderType
  /** Bot and system messages have no sender user. */
  sender_name: string | null
  body: string
  created_at: string
}

export interface Conversation {
  id: number
  status: ConversationStatus
  /** Only in the agent views. */
  user?: PersonRef
  agent: PersonRef | null
  waiting_seconds: number | null
  /** Only in the agent list. */
  last_message?: { sender_type: SenderType; preview: string; created_at: string } | null
  handed_over_at: string | null
  closed_at: string | null
  created_at: string
  updated_at: string
  messages?: ChatMessage[]
}

export interface ConversationPage {
  data: Conversation[]
  meta: { current_page: number; per_page: number; total: number; last_page: number }
}

export type AgentQueueTab = 'waiting' | 'mine' | 'all'

export interface AgentListParams {
  page: number
  status?: ConversationStatus
  mine?: 1
}
