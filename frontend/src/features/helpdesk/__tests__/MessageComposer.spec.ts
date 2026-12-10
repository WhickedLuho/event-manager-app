import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { createVuetify } from 'vuetify'
import MessageComposer from '../components/MessageComposer.vue'

// jsdom has no ResizeObserver; Vuetify's auto-grow textarea needs one.
vi.stubGlobal(
  'ResizeObserver',
  class {
    observe() {}
    unobserve() {}
    disconnect() {}
  },
)

function mountComposer() {
  return mount(MessageComposer, {
    global: { plugins: [createVuetify()] },
  })
}

describe('MessageComposer', () => {
  it('sends the trimmed text on Enter and clears the field', async () => {
    const wrapper = mountComposer()
    const textarea = wrapper.find('textarea')

    await textarea.setValue('  How do I reset my password?  ')
    await textarea.trigger('keydown', { key: 'Enter' })

    expect(wrapper.emitted('send')).toEqual([['How do I reset my password?']])
    expect((textarea.element as HTMLTextAreaElement).value).toBe('')
  })

  it('does not send on Shift+Enter or when the text is blank', async () => {
    const wrapper = mountComposer()
    const textarea = wrapper.find('textarea')

    await textarea.setValue('first line')
    await textarea.trigger('keydown', { key: 'Enter', shiftKey: true })
    await textarea.setValue('   ')
    await textarea.trigger('keydown', { key: 'Enter' })

    expect(wrapper.emitted('send')).toBeUndefined()
  })
})
