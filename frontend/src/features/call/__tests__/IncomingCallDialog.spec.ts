import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { defineComponent } from 'vue'
import { createVuetify } from 'vuetify'
import IncomingCallDialog from '../components/IncomingCallDialog.vue'

// Vuetify's dialog needs browser APIs that jsdom lacks; a plain wrapper is enough for the content.
const DialogStub = defineComponent({
  props: { modelValue: Boolean },
  template: '<div v-if="modelValue"><slot /></div>',
})

function mountDialog(props: { open: boolean; busy?: boolean }) {
  return mount(IncomingCallDialog, {
    props: { callerName: 'Anna', ...props },
    global: { plugins: [createVuetify()], stubs: { VDialog: DialogStub } },
  })
}

describe('IncomingCallDialog', () => {
  it('shows the caller name when open', () => {
    const wrapper = mountDialog({ open: true })

    expect(wrapper.text()).toContain('Incoming call')
    expect(wrapper.text()).toContain('Anna from the helpdesk is calling you.')
  })

  it('renders nothing when closed', () => {
    const wrapper = mountDialog({ open: false })

    expect(wrapper.find('[data-test="call-accept"]').exists()).toBe(false)
    expect(wrapper.text()).toBe('')
  })

  it('emits accept and decline', async () => {
    const wrapper = mountDialog({ open: true })

    await wrapper.get('[data-test="call-accept"]').trigger('click')
    await wrapper.get('[data-test="call-decline"]').trigger('click')

    expect(wrapper.emitted('accept')).toHaveLength(1)
    expect(wrapper.emitted('decline')).toHaveLength(1)
  })

  it('disables both buttons while busy', () => {
    const wrapper = mountDialog({ open: true, busy: true })

    expect(wrapper.get('[data-test="call-accept"]').attributes('disabled')).toBeDefined()
    expect(wrapper.get('[data-test="call-decline"]').attributes('disabled')).toBeDefined()
  })
})
