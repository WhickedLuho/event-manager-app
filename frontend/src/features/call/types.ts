import type { PersonRef } from '@/features/helpdesk/types'

export type CallStatus = 'ringing' | 'active' | 'declined' | 'ended'

/** Server-side call state of a conversation (sent with every change on the user's channel). */
export interface Call {
  conversation_id: number
  status: CallStatus
  caller: PersonRef
  callee: PersonRef
  started_at: string
  answered_at: string | null
  ended_at: string | null
  end_reason: string | null
}

export type SignalType = 'offer' | 'answer' | 'ice'

export interface CallSignal {
  conversation_id: number
  from_user_id: number
  type: SignalType
  payload: Record<string, unknown>
}

export type EndReason = 'hangup' | 'timeout' | 'left' | 'failed'

/**
 * What this tab is doing: calling out (agent), being called (customer),
 * setting up the audio connection, or talking.
 */
export type CallPhase = 'idle' | 'outgoing' | 'incoming' | 'connecting' | 'active'
