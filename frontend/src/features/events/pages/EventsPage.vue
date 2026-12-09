<script setup lang="ts">
import { nextTick, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { eventsApi } from '../api'
import { formatDateTime } from '../dates'
import {
  buildListParams,
  PAGE_SIZES,
  parseListQuery,
  sameQuery,
  toListQuery,
  type EventFilters,
  type TableOptions,
} from '../query'
import type { EventItem } from '../types'
import EventCreateDialog from '../components/EventCreateDialog.vue'
import EventDetailsDialog from '../components/EventDetailsDialog.vue'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { toApiError } from '@/shared/api/errors'

const headers = [
  { title: 'Title', key: 'title', sortable: true },
  { title: 'Occurrence', key: 'occurrence', sortable: true },
  { title: 'Created', key: 'created_at', sortable: true },
  { title: '', key: 'actions', sortable: false, align: 'end' as const },
]

const whenOptions = [
  { title: 'All', value: 'all' },
  { title: 'Upcoming', value: 'upcoming' },
  { title: 'Past', value: 'past' },
]

const route = useRoute()
const router = useRouter()

// The URL is the source of truth for the list state: it survives a reload, the Back button
// works, and a filtered view can be bookmarked.
const initial = parseListQuery(route.query)
const filters = reactive<EventFilters>(initial.filters)
const options = ref<TableOptions>(initial.options)

const items = ref<EventItem[]>([])
const total = ref(0)
const loading = ref(false)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

const createOpen = ref(false)
const detailsOpen = ref(false)
const editing = ref(false)
const deleteOpen = ref(false)
const deleting = ref(false)
const selected = ref<EventItem | null>(null)

let lastLoaded = ''

/** Loads the current page. Skips a request identical to the last one unless forced. */
async function load(force = false) {
  const params = buildListParams(filters, options.value)
  const key = JSON.stringify(params)
  if (!force && key === lastLoaded) return
  lastLoaded = key

  const query = toListQuery(filters, options.value)
  if (!sameQuery(query, route.query)) {
    void router.push({ query })
  }

  loading.value = true
  loadError.value = null
  try {
    const page = await eventsApi.list(params)
    items.value = page.data
    total.value = page.meta.total
  } catch (e) {
    loadError.value = toApiError(e).message
  } finally {
    loading.value = false
  }
}

function onOptions(next: TableOptions) {
  options.value = next
  void load()
}

// Back/Forward or an edited address: take the state from the URL.
let applyingRoute = false
watch(
  () => route.query,
  async (query) => {
    if (sameQuery(query, toListQuery(filters, options.value))) return
    applyingRoute = true
    const next = parseListQuery(query)
    Object.assign(filters, next.filters)
    options.value = next.options
    await nextTick()
    applyingRoute = false
    void load()
  },
)

// Filters restart from the first page; typing in the search box waits for a short pause.
let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(
  () => filters.search,
  () => {
    if (applyingRoute) return
    clearTimeout(searchTimer)
    searchTimer = setTimeout(reloadFromFirstPage, 300)
  },
)
watch(
  () => [filters.from, filters.to, filters.when],
  () => {
    if (!applyingRoute) reloadFromFirstPage()
  },
)

function reloadFromFirstPage() {
  if (options.value.page === 1) {
    void load()
  } else {
    options.value = { ...options.value, page: 1 } // the table emits update:options → load()
  }
}

function show(event: EventItem, edit: boolean) {
  selected.value = event
  editing.value = edit
  detailsOpen.value = true
}

function askDelete(event: EventItem) {
  selected.value = event
  deleteOpen.value = true
}

async function confirmDelete() {
  if (!selected.value) return
  deleting.value = true
  try {
    await eventsApi.remove(selected.value.id)
    deleteOpen.value = false
    notice.value = 'Event deleted.'
    await load(true)
  } catch (e) {
    notice.value = toApiError(e).message
  } finally {
    deleting.value = false
  }
}

function afterSave(message: string) {
  notice.value = message
  void load(true)
}
</script>

<template>
  <v-card variant="outlined">
    <v-card-title class="d-flex align-center">
      Events
      <v-spacer />
      <v-btn color="primary" prepend-icon="mdi-plus" @click="createOpen = true">New event</v-btn>
    </v-card-title>

    <v-card-text>
      <v-row dense>
        <v-col cols="12" md="4">
          <v-text-field
            v-model="filters.search"
            label="Search title or description"
            prepend-inner-icon="mdi-magnify"
            clearable
            hide-details
            @click:clear="filters.search = ''"
          />
        </v-col>
        <v-col cols="6" md="2">
          <v-text-field v-model="filters.from" label="From" type="date" hide-details />
        </v-col>
        <v-col cols="6" md="2">
          <v-text-field v-model="filters.to" label="To" type="date" hide-details />
        </v-col>
        <v-col cols="12" md="4">
          <v-btn-toggle v-model="filters.when" mandatory density="comfortable" variant="outlined">
            <v-btn v-for="option in whenOptions" :key="option.value" :value="option.value">
              {{ option.title }}
            </v-btn>
          </v-btn-toggle>
        </v-col>
      </v-row>

      <v-alert v-if="loadError" type="error" variant="tonal" class="mt-4">{{ loadError }}</v-alert>
    </v-card-text>

    <v-data-table-server
      :headers="headers"
      :items="items"
      :items-length="total"
      :loading="loading"
      :page="options.page"
      :items-per-page="options.itemsPerPage"
      :sort-by="options.sortBy"
      :items-per-page-options="PAGE_SIZES"
      must-sort
      no-data-text="No events found."
      @update:options="onOptions"
    >
      <template #[`item.occurrence`]="{ item }">{{ formatDateTime(item.occurrence) }}</template>
      <template #[`item.created_at`]="{ item }">{{ formatDateTime(item.created_at) }}</template>
      <template #[`item.actions`]="{ item }">
        <v-btn
          icon="mdi-eye"
          size="small"
          variant="text"
          aria-label="View"
          @click="show(item, false)"
        />
        <v-btn
          icon="mdi-pencil"
          size="small"
          variant="text"
          aria-label="Edit description"
          @click="show(item, true)"
        />
        <v-btn
          icon="mdi-delete"
          size="small"
          variant="text"
          color="error"
          aria-label="Delete"
          @click="askDelete(item)"
        />
      </template>
    </v-data-table-server>
  </v-card>

  <EventCreateDialog v-model="createOpen" @created="afterSave('Event created.')" />
  <EventDetailsDialog
    v-model="detailsOpen"
    :event="selected"
    :editing="editing"
    @updated="afterSave('Description updated.')"
  />
  <ConfirmDialog
    v-model="deleteOpen"
    title="Delete event?"
    :text="`“${selected?.title}” will be removed from your list.`"
    confirm-label="Delete"
    :loading="deleting"
    @confirm="confirmDelete"
  />

  <v-snackbar :model-value="notice !== null" :timeout="3000" @update:model-value="notice = null">
    {{ notice }}
  </v-snackbar>
</template>
