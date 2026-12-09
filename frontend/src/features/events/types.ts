export interface EventItem {
  id: number
  title: string
  /** ISO 8601 in UTC; shown in the browser's time zone. */
  occurrence: string
  description: string | null
  created_at: string
  updated_at: string
}

export interface EventPage {
  data: EventItem[]
  meta: { current_page: number; per_page: number; total: number; last_page: number }
}

export interface NewEvent {
  title: string
  occurrence: string
  description: string | null
}

export type EventSortKey = 'occurrence' | 'title' | 'created_at'

export interface EventListParams {
  page: number
  per_page: number
  sort: EventSortKey
  direction: 'asc' | 'desc'
  search?: string
  from?: string
  to?: string
  when?: 'past' | 'upcoming'
}
