<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { http } from '@/shared/api/http'

type Status = 'checking' | 'ok' | 'fail' | 'unreachable'

const status = ref<Status>('checking')

const labels: Record<Status, string> = {
  checking: 'API: checking…',
  ok: 'API: ok',
  fail: 'API: degraded',
  unreachable: 'API: unreachable',
}

const colors: Record<Status, string> = {
  checking: 'grey',
  ok: 'success',
  fail: 'warning',
  unreachable: 'error',
}

onMounted(async () => {
  try {
    const { data } = await http.get<{ status: string }>('/health')
    status.value = data.status === 'ok' ? 'ok' : 'fail'
  } catch (error: unknown) {
    // A 503 still means the backend answered; only a missing response is "unreachable".
    const hasResponse = typeof error === 'object' && error !== null && 'response' in error
    status.value = hasResponse && error.response ? 'fail' : 'unreachable'
  }
})
</script>

<template>
  <v-chip role="status" :color="colors[status]" size="small" variant="flat" data-test="api-status">
    {{ labels[status] }}
  </v-chip>
</template>
