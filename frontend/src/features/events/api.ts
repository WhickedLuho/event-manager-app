import { http } from '@/shared/api/http'
import type { EventItem, EventListParams, EventPage, NewEvent } from './types'

export const eventsApi = {
  async list(params: EventListParams): Promise<EventPage> {
    return (await http.get<EventPage>('/events', { params })).data
  },

  async create(event: NewEvent): Promise<EventItem> {
    return (await http.post<{ data: EventItem }>('/events', event)).data.data
  },

  async get(id: number): Promise<EventItem> {
    return (await http.get<{ data: EventItem }>(`/events/${id}`)).data.data
  },

  /** Only the description can change (K-07). */
  async updateDescription(id: number, description: string | null): Promise<EventItem> {
    return (await http.patch<{ data: EventItem }>(`/events/${id}`, { description })).data.data
  },

  async remove(id: number): Promise<void> {
    await http.delete(`/events/${id}`)
  },
}
