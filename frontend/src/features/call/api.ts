import { http } from '@/shared/api/http'
import type { Call, EndReason, SignalType } from './types'

const url = (conversationId: number, action = '') =>
  `/helpdesk/conversations/${conversationId}/call${action ? `/${action}` : ''}`

/** Voice call of a conversation: the assigned agent starts it, the customer answers. */
export const callApi = {
  async start(conversationId: number): Promise<Call> {
    return (await http.post<{ data: Call }>(url(conversationId))).data.data
  },

  async accept(conversationId: number): Promise<Call> {
    return (await http.post<{ data: Call }>(url(conversationId, 'accept'))).data.data
  },

  async decline(conversationId: number): Promise<void> {
    await http.post(url(conversationId, 'decline'))
  },

  async end(conversationId: number, reason: EndReason): Promise<void> {
    await http.post(url(conversationId, 'end'), { reason })
  },

  /** Relays a WebRTC setup message (offer, answer, ICE candidate) to the other party. */
  async signal(conversationId: number, type: SignalType, payload: object): Promise<void> {
    await http.post(url(conversationId, 'signal'), { type, payload })
  },
}
