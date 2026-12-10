<script setup lang="ts">
defineProps<{
  open: boolean
  callerName: string
  /** Accepting is in progress: Accept shows a spinner and both buttons are disabled. */
  busy?: boolean
}>()
const emit = defineEmits<{ accept: []; decline: [] }>()
</script>

<template>
  <v-dialog :model-value="open" max-width="360" persistent @keydown.esc="emit('decline')">
    <v-card prepend-icon="mdi-phone-ring" title="Incoming call">
      <v-card-text>
        <p>{{ callerName }} from the helpdesk is calling you.</p>
        <p class="text-caption text-medium-emphasis mt-2">
          Your browser will ask for microphone access.
        </p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn
          color="error"
          variant="tonal"
          prepend-icon="mdi-phone-hangup"
          :disabled="busy"
          data-test="call-decline"
          @click="emit('decline')"
        >
          Decline
        </v-btn>
        <v-btn
          color="success"
          variant="flat"
          prepend-icon="mdi-phone"
          :loading="busy"
          :disabled="busy"
          data-test="call-accept"
          @click="emit('accept')"
        >
          Accept
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
