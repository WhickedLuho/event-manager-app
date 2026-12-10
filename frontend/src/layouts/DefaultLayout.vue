<script setup lang="ts">
import { onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { isAgent, logout, session } from '@/features/auth/session'
import ChatPanel from '@/features/helpdesk/components/ChatPanel.vue'
import ApiStatus from '@/shared/components/ApiStatus.vue'
import { disconnectEcho } from '@/shared/realtime/echo'

const router = useRouter()
const chatOpen = ref(false)

// Leaving the signed-in layout (logout, expired session) also closes the WebSocket.
onUnmounted(disconnectEcho)

async function signOut() {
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
