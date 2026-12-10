import { getEcho } from '@/shared/realtime/echo'
import type { Call, CallSignal } from './types'

export interface CallListeners {
  onCall: (call: Call) => void
  onSignal: (signal: CallSignal) => void
}

/** Listens to the user's own private channel (call state and WebRTC setup messages). */
export function listenToCalls(userId: number, listeners: CallListeners): () => void {
  const name = `user.${userId}`

  getEcho()
    .private(name)
    .listen('.call.updated', (event: { call: Call }) => listeners.onCall(event.call))
    .listen('.call.signal', (event: CallSignal) => listeners.onSignal(event))

  return () => getEcho().leave(name)
}
