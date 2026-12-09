<script setup lang="ts">
import ApiStatus from '@/shared/components/ApiStatus.vue'
</script>

<template>
  <v-app-bar color="primary" density="comfortable">
    <v-app-bar-title>Event Manager</v-app-bar-title>
    <v-btn to="/events" variant="text">Events</v-btn>
    <!-- Visible only for helpdesk agents once roles exist (step 3). -->
    <v-btn to="/agent" variant="text">Agent</v-btn>
    <v-btn to="/profile" variant="text">Profile</v-btn>
    <v-btn to="/login" variant="text" prepend-icon="mdi-logout">Logout</v-btn>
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
