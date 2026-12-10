<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { isAgent, logout, session } from '@/features/auth/session'
import CallBar from '@/features/call/components/CallBar.vue'
import IncomingCallDialog from '@/features/call/components/IncomingCallDialog.vue'
import {
  acceptCall,
  declineCall,
  hangUp,
  listenForCalls,
  peerName,
  toggleMute,
  voiceCall,
} from '@/features/call/voiceCall'
import ChatPanel from '@/features/helpdesk/components/ChatPanel.vue'
import ApiStatus from '@/shared/components/ApiStatus.vue'
import { disconnectEcho } from '@/shared/realtime/echo'

const router = useRouter()
const chatOpen = ref(false)

// Calls can arrive on any page, so the layout listens for them and shows the call UI.
let stopCalls: (() => void) | null = null
onMounted(() => {
  if (session.user) stopCalls = listenForCalls(session.user.id)
})

// Leaving the signed-in layout (logout, expired session) ends a call and closes the WebSocket.
onUnmounted(() => {
  stopCalls?.()
  disconnectEcho()
})

async function signOut() {
  // While the token is still valid, so the other party learns at once that the call ended.
  await hangUp('left')
  await logout()
  await router.replace('/login')
}
</script>

<template>
  <v-app-bar color="primary" density="comfortable">
    <v-app-bar-title>Event Manager</v-app-bar-title>
    <v-btn to="/events" variant="text">Events</v-btn>
    <v-btn v-if="isAgent" to="/agent" variant="text">Agent</v-btn>
    <v-btn to="/profile" variant="text">Profile</v-btn>
    <span class="mx-3 text-body-2" data-test="current-user">
      {{ session.user?.name }}
      <v-chip size="x-small" variant="outlined" class="ml-1">{{ session.user?.role }}</v-chip>
    </span>
    <v-btn variant="text" prepend-icon="mdi-logout" @click="signOut">Logout</v-btn>
    <ApiStatus class="mx-3" />
  </v-app-bar>

  <v-main>
    <v-container>
      <router-view />
    </v-container>
  </v-main>

  <ChatPanel v-model="chatOpen" />

  <IncomingCallDialog
    :open="voiceCall.phase === 'incoming'"
    :caller-name="peerName"
    :busy="voiceCall.busy"
    @accept="acceptCall"
    @decline="declineCall"
  />
  <CallBar
    :phase="voiceCall.phase"
    :peer-name="peerName"
    :seconds="voiceCall.seconds"
    :muted="voiceCall.muted"
    @toggle-mute="toggleMute"
    @hang-up="hangUp()"
  />
  <v-snackbar
    :model-value="voiceCall.notice !== null"
    :timeout="4000"
    location="top"
    data-test="call-notice"
    @update:model-value="voiceCall.notice = null"
  >
    {{ voiceCall.notice }}
  </v-snackbar>

  <v-btn
    v-if="!chatOpen"
    icon="mdi-chat"
    color="primary"
    size="large"
    position="fixed"
    location="bottom end"
    class="ma-6"
    aria-label="Open helpdesk chat"
    data-test="chat-button"
    @click="chatOpen = true"
  />
</template>
