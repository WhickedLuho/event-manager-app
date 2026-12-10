import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { updateUser } from '@/features/auth/session'
import { callApi } from '../api'
import type { Call } from '../types'
import {
  acceptCall,
  handleCall,
  handleSignal,
  hangUp,
  peerName,
  RING_TIMEOUT_MS,
  startCall,
  toggleMute,
  voiceCall,
} from '../voiceCall'

vi.mock('../api', () => ({
  callApi: {
    start: vi.fn(),
    accept: vi.fn(),
    decline: vi.fn(),
    end: vi.fn(),
    signal: vi.fn(),
  },
}))
vi.mock('../realtime', () => ({ listenToCalls: vi.fn(() => () => undefined) }))

const agent = { id: 2, name: 'Agent Jana' }
const customer = { id: 1, name: 'Demo User' }

const call = (status: Call['status'], extra: Partial<Call> = {}): Call => ({
  conversation_id: 7,
  status,
  caller: agent,
  callee: customer,
  started_at: '2026-12-10T10:00:00Z',
  answered_at: status === 'active' ? '2026-12-10T10:00:05Z' : null,
  ended_at: null,
  end_reason: null,
  ...extra,
})

/** Minimal RTCPeerConnection: records what the call code does with it. */
class FakePeer {
  static last: FakePeer
  remoteDescription: RTCSessionDescriptionInit | null = null
  connectionState = 'new'
  candidates: RTCIceCandidateInit[] = []
  tracks: MediaStreamTrack[] = []
  closed = false
  onicecandidate: ((event: { candidate: unknown }) => void) | null = null
  ontrack: (() => void) | null = null
  onconnectionstatechange: (() => void) | null = null

  constructor() {
    FakePeer.last = this
  }
  addTrack(track: MediaStreamTrack) {
    this.tracks.push(track)
  }
  async createOffer() {
    return { type: 'offer', sdp: 'offer-sdp' }
  }
  async createAnswer() {
    return { type: 'answer', sdp: 'answer-sdp' }
  }
  async setLocalDescription() {}
  async setRemoteDescription(description: RTCSessionDescriptionInit) {
    this.remoteDescription = description
  }
  async addIceCandidate(candidate: RTCIceCandidateInit) {
    this.candidates.push(candidate)
  }
  close() {
    this.closed = true
  }
  connect() {
    this.connectionState = 'connected'
    this.onconnectionstatechange?.()
  }
}

const track = { enabled: true, stop: vi.fn() }
const getUserMedia = vi.fn()

function signedInAs(user: { id: number; name: string }, role: 'user' | 'agent') {
  updateUser({
    ...user,
    email: 'x@example.test',
    role,
    must_change_password: false,
    mfa_enabled: false,
  })
}

const flush = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('voice call', () => {
  beforeEach(() => {
    vi.stubGlobal('RTCPeerConnection', FakePeer)
    vi.stubGlobal('navigator', { mediaDevices: { getUserMedia } })
    getUserMedia.mockResolvedValue({
      getTracks: () => [track],
      getAudioTracks: () => [track],
    })
    track.enabled = true
    track.stop.mockClear()
    vi.mocked(callApi.end).mockResolvedValue()
    vi.mocked(callApi.signal).mockResolvedValue()
  })

  afterEach(async () => {
    vi.useRealTimers()
    await hangUp()
    vi.clearAllMocks()
    voiceCall.notice = null
  })

  it('agent: rings the customer and gives up after the timeout', async () => {
    vi.useFakeTimers()
    signedInAs(agent, 'agent')
    vi.mocked(callApi.start).mockResolvedValue(call('ringing'))

    await startCall(7)
    expect(voiceCall.phase).toBe('outgoing')
    expect(peerName.value).toBe('Demo User')

    vi.advanceTimersByTime(RING_TIMEOUT_MS)
    expect(voiceCall.phase).toBe('idle')
    expect(voiceCall.notice).toBe('No answer.')
    expect(callApi.end).toHaveBeenCalledWith(7, 'timeout')
  })

  it('agent: sends the offer once accepted and applies the answer and early candidates', async () => {
    signedInAs(agent, 'agent')
    vi.mocked(callApi.start).mockResolvedValue(call('ringing'))
    await startCall(7)

    handleCall(call('active'))
    await flush()
    expect(voiceCall.phase).toBe('connecting')
    expect(callApi.signal).toHaveBeenCalledWith(7, 'offer', { type: 'offer', sdp: 'offer-sdp' })

    const peer = FakePeer.last
    handleSignal({ conversation_id: 7, from_user_id: 1, type: 'ice', payload: { candidate: 'a' } })
    handleSignal({
      conversation_id: 7,
      from_user_id: 1,
      type: 'answer',
      payload: { type: 'answer', sdp: 's' },
    })
    await flush()

    expect(peer.remoteDescription).toEqual({ type: 'answer', sdp: 's' })
    expect(peer.candidates).toEqual([{ candidate: 'a' }])

    peer.connect()
    expect(voiceCall.phase).toBe('active')
  })

  it('customer: gets the incoming call, accepts it and answers the offer', async () => {
    signedInAs(customer, 'user')
    handleCall(call('ringing'))
    expect(voiceCall.phase).toBe('incoming')
    expect(peerName.value).toBe('Agent Jana')

    vi.mocked(callApi.accept).mockResolvedValue(call('active'))
    await acceptCall()

    expect(getUserMedia).toHaveBeenCalledWith({
      audio: { echoCancellation: true, noiseSuppression: true },
      video: false,
    })
    expect(voiceCall.phase).toBe('connecting')
    expect(FakePeer.last.tracks).toEqual([track])

    handleSignal({
      conversation_id: 7,
      from_user_id: 2,
      type: 'offer',
      payload: { type: 'offer', sdp: 'o' },
    })
    await flush()
    expect(callApi.signal).toHaveBeenCalledWith(7, 'answer', { type: 'answer', sdp: 'answer-sdp' })
  })

  it('stops ringing when the call was answered in another tab', () => {
    signedInAs(customer, 'user')
    handleCall(call('ringing'))

    handleCall(call('active'))

    expect(voiceCall.phase).toBe('idle')
    expect(callApi.end).not.toHaveBeenCalled()
  })

  it('ignores calls meant for someone else', () => {
    signedInAs({ id: 9, name: 'Other' }, 'user')
    handleCall(call('ringing'))
    expect(voiceCall.phase).toBe('idle')
  })

  it('mutes the microphone and releases everything when the other party hangs up', async () => {
    signedInAs(customer, 'user')
    handleCall(call('ringing'))
    vi.mocked(callApi.accept).mockResolvedValue(call('active'))
    await acceptCall()
    const peer = FakePeer.last
    peer.connect()

    toggleMute()
    expect(voiceCall.muted).toBe(true)
    expect(track.enabled).toBe(false)

    handleCall(call('ended', { end_reason: 'hangup' }))
    expect(voiceCall.phase).toBe('idle')
    expect(voiceCall.notice).toBe('Call ended.')
    expect(peer.closed).toBe(true)
    expect(track.stop).toHaveBeenCalled()
  })

  it('ends the call when the microphone is blocked', async () => {
    signedInAs(customer, 'user')
    handleCall(call('ringing'))
    getUserMedia.mockRejectedValue(new DOMException('denied', 'NotAllowedError'))

    await acceptCall()

    expect(callApi.accept).not.toHaveBeenCalled()
    expect(callApi.end).toHaveBeenCalledWith(7, 'failed')
    expect(voiceCall.phase).toBe('idle')
    expect(voiceCall.notice).toContain('Microphone access was blocked')
  })
})
