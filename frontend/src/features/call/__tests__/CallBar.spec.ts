import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { createVuetify } from 'vuetify'
import CallBar from '../components/CallBar.vue'
import type { CallPhase } from '../types'

function mountBar(phase: CallPhase, muted = false) {
  return mount(CallBar, {
    props: { phase, peerName: 'Anna', seconds: 7, muted },
    global: { plugins: [createVuetify()] },
  })
}

describe('CallBar', () => {
  it.each<CallPhase>(['idle', 'incoming'])('renders nothing when %s', (phase) => {
    expect(mountBar(phase).find('[data-test="call-bar"]').exists()).toBe(false)
  })

  it.each<[CallPhase, string]>([
    ['outgoing', 'Calling Anna…'],
    ['connecting', 'Connecting to Anna…'],
    ['active', 'On call with Anna · 0:07'],
  ])('shows the status for %s', (phase, text) => {
    expect(mountBar(phase).get('[data-test="call-status"]').text()).toBe(text)
  })

  it('shows the mute button only during an active call', () => {
    expect(mountBar('outgoing').find('[data-test="call-mute"]').exists()).toBe(false)
    expect(mountBar('connecting').find('[data-test="call-mute"]').exists()).toBe(false)
    expect(mountBar('active').find('[data-test="call-mute"]').exists()).toBe(true)
  })

  it('emits toggle-mute and hang-up', async () => {
    const wrapper = mountBar('active')

    await wrapper.get('[data-test="call-mute"]').trigger('click')
    await wrapper.get('[data-test="call-hangup"]').trigger('click')

    expect(wrapper.emitted('toggle-mute')).toHaveLength(1)
    expect(wrapper.emitted('hang-up')).toHaveLength(1)
  })

  it('reflects the mute state in aria-pressed and the label', () => {
    const unmuted = mountBar('active', false).get('[data-test="call-mute"]')
    expect(unmuted.attributes('aria-pressed')).toBe('false')
    expect(unmuted.attributes('aria-label')).toBe('Mute microphone')

    const muted = mountBar('active', true).get('[data-test="call-mute"]')
    expect(muted.attributes('aria-pressed')).toBe('true')
    expect(muted.attributes('aria-label')).toBe('Unmute microphone')
  })
})
