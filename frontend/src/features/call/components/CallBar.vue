<script setup lang="ts">
import { computed } from 'vue'
import { formatDuration } from '../format'
import type { CallPhase } from '../types'

const props = defineProps<{
  phase: CallPhase
  peerName: string
  seconds: number
  muted: boolean
}>()
const emit = defineEmits<{ 'toggle-mute': []; 'hang-up': [] }>()

const visible = computed(() => ['outgoing', 'connecting', 'active'].includes(props.phase))

const status = computed(() => {
  switch (props.phase) {
    case 'outgoing':
      return `Calling ${props.peerName}…`
    case 'connecting':
      return `Connecting to ${props.peerName}…`
    case 'active':
      return `On call with ${props.peerName} · ${formatDuration(props.seconds)}`
    default:
      return ''
  }
})
</script>

<template>
  <v-sheet
    v-if="visible"
    class="call-bar d-flex align-center ga-2 py-1 pl-4 pr-1"
    :color="phase === 'active' ? 'success' : 'surface-variant'"
    elevation="6"
    rounded="pill"
    data-test="call-bar"
  >
    <v-icon icon="mdi-phone" size="small" />
    <span class="text-body-2" data-test="call-status" aria-live="polite">{{ status }}</span>
    <v-btn
      v-if="phase === 'active'"
      :icon="muted ? 'mdi-microphone-off' : 'mdi-microphone'"
      :aria-label="muted ? 'Unmute microphone' : 'Mute microphone'"
      :aria-pressed="muted"
      variant="text"
      size="small"
      data-test="call-mute"
      @click="emit('toggle-mute')"
    />
    <v-btn
      icon="mdi-phone-hangup"
      aria-label="Hang up"
      color="error"
      variant="flat"
      size="small"
      data-test="call-hangup"
      @click="emit('hang-up')"
    />
  </v-sheet>
</template>

<style scoped>
.call-bar {
  position: fixed;
  top: 72px;
  left: 50%;
  transform: translateX(-50%);
  z-index: 2000;
}
</style>
