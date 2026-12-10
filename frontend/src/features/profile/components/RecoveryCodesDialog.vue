<script setup lang="ts">
import { ref } from 'vue'

const props = defineProps<{ codes: string[] }>()
const open = defineModel<boolean>({ required: true })
const copied = ref(false)

async function copy(): Promise<void> {
  await navigator.clipboard.writeText(props.codes.join('\n'))
  copied.value = true
}

function download(): void {
  const blob = new Blob([props.codes.join('\n') + '\n'], { type: 'text/plain' })
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = 'event-manager-recovery-codes.txt'
  link.click()
  URL.revokeObjectURL(link.href)
}
</script>

<template>
  <v-dialog v-model="open" max-width="460" persistent>
    <v-card title="Recovery codes">
      <v-card-text>
        <p class="mb-4">
          Save these codes somewhere safe. Each code works once, if you cannot use your
          authenticator app. They are shown only now.
        </p>
        <v-sheet border rounded class="codes pa-4 mb-4" data-test="recovery-codes">
          <code v-for="code in codes" :key="code">{{ code }}</code>
        </v-sheet>
        <div class="d-flex ga-2">
          <v-btn variant="tonal" prepend-icon="mdi-content-copy" @click="copy">
            {{ copied ? 'Copied' : 'Copy' }}
          </v-btn>
          <v-btn variant="tonal" prepend-icon="mdi-download" @click="download">Download</v-btn>
        </div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn color="primary" variant="flat" @click="open = false">I have saved them</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.codes {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
  font-size: 1rem;
}
</style>
