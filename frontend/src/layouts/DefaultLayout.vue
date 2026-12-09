<script setup lang="ts">
import { useRouter } from 'vue-router'
import { isAgent, logout, session } from '@/features/auth/session'
import ApiStatus from '@/shared/components/ApiStatus.vue'

const router = useRouter()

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

  <!-- Helpdesk chat panel opens from here (step 6). -->
  <v-btn
    icon="mdi-chat"
    color="primary"
    size="large"
    position="fixed"
    location="bottom end"
    class="ma-6"
    aria-label="Open helpdesk chat"
    disabled
  />
</template>
