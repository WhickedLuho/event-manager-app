import { computed, reactive } from 'vue'
import { session } from '@/features/auth/session'
import { toApiError } from '@/shared/api/errors'
import { callApi } from './api'
import { listenToCalls } from './realtime'
import type { Call, CallPhase, CallSignal, EndReason } from './types'

/** The caller gives up after this long without an answer. */
export const RING_TIMEOUT_MS = 30_000

/**
 * The voice call of this tab (at most one). The agent calls, the customer answers;
 * the audio goes peer to peer over WebRTC, and the API relays only the setup
 * messages (offer, answer, ICE candidates) through the users' private channels.
 * Without STUN/TURN servers this works on localhost and on a local network.
 */
export const voiceCall = reactive<{
  phase: CallPhase
  call: Call | null
  muted: boolean
  seconds: number
  busy: boolean
  /** Short message after a call, e.g. "Call declined." */
  notice: string | null
}>({ phase: 'idle', call: null, muted: false, seconds: 0, busy: false, notice: null })

/** The other party's name. */
export const peerName = computed(() => {
  const call = voiceCall.call
  if (!call) return ''
  return call.caller.id === session.user?.id ? call.callee.name : call.caller.name
})

let peer: RTCPeerConnection | null = null
let microphone: MediaStream | null = null
let speaker: HTMLAudioElement | null = null
let pendingCandidates: RTCIceCandidateInit[] = []
let signals: Promise<void> = Promise.resolve()
let ringTimer: ReturnType<typeof setTimeout> | undefined
let clock: ReturnType<typeof setInterval> | undefined

/** Agent: calls the customer of a claimed conversation. */
export async function startCall(conversationId: number): Promise<void> {
  if (voiceCall.phase !== 'idle') return
  voiceCall.busy = true
  voiceCall.notice = null
  try {
    voiceCall.call = await callApi.start(conversationId)
    voiceCall.phase = 'outgoing'
    ringTimer = setTimeout(() => {
      if (voiceCall.phase === 'outgoing') void hangUp('timeout', 'No answer.')
    }, RING_TIMEOUT_MS)
  } catch (error) {
    voiceCall.notice = toApiError(error).message
  } finally {
    voiceCall.busy = false
  }
}

/** Customer: accepts the incoming call (asks for the microphone first). */
export async function acceptCall(): Promise<void> {
  const call = voiceCall.call
  if (voiceCall.phase !== 'incoming' || !call) return
  voiceCall.busy = true
  try {
    await openMicrophone()
    // The connection must exist before the accept: the agent's offer may arrive before the response.
    createPeer(call.conversation_id)
    voiceCall.call = await callApi.accept(call.conversation_id)
    voiceCall.phase = 'connecting'
  } catch (error) {
    reset(microphoneError(error) ?? toApiError(error).message)
    void callApi.end(call.conversation_id, 'failed').catch(() => undefined)
  } finally {
    voiceCall.busy = false
  }
}

export async function declineCall(): Promise<void> {
  const call = voiceCall.call
  if (!call) return
  reset(null)
  await callApi.decline(call.conversation_id).catch(() => undefined)
}

/** Ends the call here at once, then tells the server (which tells the other party). */
export async function hangUp(
  reason: EndReason = 'hangup',
  notice: string | null = null,
): Promise<void> {
  const call = voiceCall.call
  if (!call) return
  reset(notice)
  await callApi.end(call.conversation_id, reason).catch(() => undefined)
}

export function toggleMute(): void {
  voiceCall.muted = !voiceCall.muted
  microphone?.getAudioTracks().forEach((track) => (track.enabled = !voiceCall.muted))
}

/**
 * Listens for calls of the signed-in user while the signed-in layout is open.
 * The returned function stops listening and ends a running call.
 */
export function listenForCalls(userId: number): () => void {
  const stopListening = listenToCalls(userId, { onCall: handleCall, onSignal: handleSignal })
  window.addEventListener('pagehide', endOnPageLeave)

  return () => {
    window.removeEventListener('pagehide', endOnPageLeave)
    stopListening()
    void hangUp('left')
  }
}

/** Call state from the server (also echoes the changes this tab made). */
export function handleCall(call: Call): void {
  const mine = voiceCall.call?.conversation_id === call.conversation_id

  if (call.status === 'ringing') {
    if (voiceCall.phase === 'idle' && call.callee.id === session.user?.id) {
      voiceCall.call = call
      voiceCall.phase = 'incoming'
      voiceCall.notice = null
    }
    return
  }

  if (!mine) return

  if (call.status === 'active' && voiceCall.phase === 'incoming' && !voiceCall.busy) {
    // Answered in another tab of this user: this tab stops ringing.
    reset(null)
  } else if (call.status === 'active' && voiceCall.phase === 'outgoing') {
    // The customer accepted: the caller sends the offer.
    clearTimeout(ringTimer)
    voiceCall.call = call
    voiceCall.phase = 'connecting'
    void sendOffer(call.conversation_id)
  } else if (call.status === 'declined') {
    reset(call.caller.id === session.user?.id ? 'Call declined.' : null)
  } else if (call.status === 'ended') {
    reset(call.end_reason === 'timeout' ? 'Missed call.' : 'Call ended.')
  }
}

/** WebRTC setup messages from the other party, applied one after the other. */
export function handleSignal(signal: CallSignal): void {
  signals = signals
    .then(() => applySignal(signal))
    .catch((error: unknown) => {
      console.error('Call setup failed', error)
      fail()
    })
}

async function applySignal(signal: CallSignal): Promise<void> {
  if (!peer || voiceCall.call?.conversation_id !== signal.conversation_id) return
  const conversationId = signal.conversation_id

  if (signal.type === 'offer') {
    await peer.setRemoteDescription(signal.payload as unknown as RTCSessionDescriptionInit)
    await addPendingCandidates()
    const answer = await peer.createAnswer()
    await peer.setLocalDescription(answer)
    await callApi.signal(conversationId, 'answer', { type: answer.type, sdp: answer.sdp })
  } else if (signal.type === 'answer') {
    await peer.setRemoteDescription(signal.payload as unknown as RTCSessionDescriptionInit)
    await addPendingCandidates()
  } else if (peer.remoteDescription) {
    await peer.addIceCandidate(signal.payload as RTCIceCandidateInit)
  } else {
    // Candidates may arrive before the offer/answer is applied.
    pendingCandidates.push(signal.payload as RTCIceCandidateInit)
  }
}

async function sendOffer(conversationId: number): Promise<void> {
  try {
    await openMicrophone()
    const connection = createPeer(conversationId)
    const offer = await connection.createOffer()
    await connection.setLocalDescription(offer)
    await callApi.signal(conversationId, 'offer', { type: offer.type, sdp: offer.sdp })
  } catch (error) {
    void hangUp('failed', microphoneError(error) ?? 'The call could not be connected.')
  }
}

async function openMicrophone(): Promise<void> {
  if (!navigator.mediaDevices?.getUserMedia) {
    throw new DOMException('No microphone support', 'NotSupportedError')
  }
  microphone ??= await navigator.mediaDevices.getUserMedia({
    // Asked for explicitly: not every browser turns them on by default.
    audio: { echoCancellation: true, noiseSuppression: true },
    video: false,
  })
}

function createPeer(conversationId: number): RTCPeerConnection {
  const connection = new RTCPeerConnection({ iceServers: [] })
  peer = connection
  microphone?.getTracks().forEach((track) => connection.addTrack(track, microphone!))

  connection.onicecandidate = (event) => {
    if (event.candidate) {
      void callApi.signal(conversationId, 'ice', event.candidate.toJSON()).catch(() => undefined)
    }
  }
  connection.ontrack = (event) => {
    speaker ??= new Audio()
    speaker.autoplay = true
    speaker.srcObject = event.streams[0] ?? null
    void speaker.play().catch(() => undefined)
  }
  connection.onconnectionstatechange = () => {
    if (connection.connectionState === 'connected') markActive()
    if (connection.connectionState === 'failed') fail()
  }

  return connection
}

async function addPendingCandidates(): Promise<void> {
  const candidates = pendingCandidates
  pendingCandidates = []
  for (const candidate of candidates) {
    await peer?.addIceCandidate(candidate)
  }
}

function markActive(): void {
  if (voiceCall.phase === 'active') return
  voiceCall.phase = 'active'
  voiceCall.seconds = 0
  clock = setInterval(() => voiceCall.seconds++, 1000)
}

function fail(): void {
  void hangUp('failed', 'The call was disconnected.')
}

/** Closing the tab: a normal request may be cancelled, a keepalive fetch is not. */
function endOnPageLeave(): void {
  const call = voiceCall.call
  if (!call || !session.accessToken) return
  void fetch(`/api/helpdesk/conversations/${call.conversation_id}/call/end`, {
    method: 'POST',
    keepalive: true,
    headers: {
      Authorization: `Bearer ${session.accessToken}`,
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify({ reason: 'left' }),
  }).catch(() => undefined)
}

function microphoneError(error: unknown): string | null {
  if (!(error instanceof DOMException)) return null
  return error.name === 'NotAllowedError'
    ? 'Microphone access was blocked. Allow it in the browser to take calls.'
    : 'No microphone is available.'
}

/** Releases the microphone and the connection, and returns to idle. */
function reset(notice: string | null): void {
  clearTimeout(ringTimer)
  clearInterval(clock)
  peer?.close()
  peer = null
  microphone?.getTracks().forEach((track) => track.stop())
  microphone = null
  if (speaker) speaker.srcObject = null
  pendingCandidates = []
  Object.assign(voiceCall, { phase: 'idle', call: null, muted: false, seconds: 0, notice })
}
