<script setup lang="ts">
import { formatWaiting, statusColors, statusLabels } from '@/features/helpdesk/messages'
import type { AgentQueueTab, ConversationPage } from '@/features/helpdesk/types'

defineProps<{
  list: ConversationPage | null
  loading: boolean
  selectedId: number | null
}>()
defineEmits<{ select: [id: number] }>()

const tab = defineModel<AgentQueueTab>('tab', { required: true })
const page = defineModel<number>('page', { required: true })
</script>

<template>
  <v-card variant="outlined">
    <v-tabs v-model="tab" grow density="compact">
      <v-tab value="waiting">Waiting</v-tab>
      <v-tab value="mine">Mine</v-tab>
      <v-tab value="all">All</v-tab>
    </v-tabs>
    <v-progress-linear v-if="loading" indeterminate />

    <v-list v-if="list && list.data.length > 0" lines="two" density="compact">
      <v-list-item
        v-for="item in list.data"
        :key="item.id"
        :active="item.id === selectedId"
        :data-test="`queue-item-${item.id}`"
        @click="$emit('select', item.id)"
      >
        <v-list-item-title>{{ item.user?.name ?? `Conversation #${item.id}` }}</v-list-item-title>
        <v-list-item-subtitle>{{
          item.last_message?.preview ?? 'No messages yet'
        }}</v-list-item-subtitle>
        <template #append>
          <div class="d-flex flex-column align-end ga-1">
            <v-chip size="x-small" :color="statusColors[item.status]" variant="flat">
              {{ statusLabels[item.status] }}
            </v-chip>
            <span v-if="item.waiting_seconds !== null" class="text-caption">
              {{ formatWaiting(item.waiting_seconds) }}
            </span>
          </div>
        </template>
      </v-list-item>
    </v-list>
    <v-card-text v-else-if="!loading" class="text-medium-emphasis">
      No conversations here.
    </v-card-text>

    <v-pagination
      v-if="list && list.meta.last_page > 1"
      v-model="page"
      :length="list.meta.last_page"
      density="compact"
      total-visible="5"
    />
  </v-card>
</template>
