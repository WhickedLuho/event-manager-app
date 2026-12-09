import { localDayEndUtc, localDayStartUtc } from './dates'
import type { EventListParams, EventSortKey } from './types'

export interface EventFilters {
  search: string
  /** Local days from <input type="date">, e.g. "2026-12-20". */
  from: string
  to: string
  when: 'all' | 'past' | 'upcoming'
}

/** The part of Vuetify's server table options we use. */
export interface TableOptions {
  page: number
  itemsPerPage: number
  sortBy: { key: string; order?: 'asc' | 'desc' | boolean }[]
}

export const PAGE_SIZES = [20, 30, 50, 80]

const SORT_KEYS: EventSortKey[] = ['occurrence', 'title', 'created_at']

export function buildListParams(filters: EventFilters, options: TableOptions): EventListParams {
  const sort = options.sortBy[0]
  const key = SORT_KEYS.find((candidate) => candidate === sort?.key) ?? 'occurrence'

  const params: EventListParams = {
    page: options.page,
    per_page: PAGE_SIZES.includes(options.itemsPerPage) ? options.itemsPerPage : PAGE_SIZES[0]!,
    sort: key,
    direction: sort?.order === 'desc' ? 'desc' : 'asc',
  }

  // Vuetify's clear button sets null for a moment.
  const search = (filters.search ?? '').trim()
  if (search) params.search = search
  if (filters.from) params.from = localDayStartUtc(filters.from)
  if (filters.to) params.to = localDayEndUtc(filters.to)
  if (filters.when !== 'all') params.when = filters.when

  return params
}

const DEFAULT_OPTIONS: TableOptions = {
  page: 1,
  itemsPerPage: PAGE_SIZES[0]!,
  sortBy: [{ key: 'occurrence', order: 'asc' }],
}

type QueryValue = string | null | (string | null)[] | undefined

function first(value: QueryValue): string {
  return (Array.isArray(value) ? value[0] : value) ?? ''
}

const DAY = /^\d{4}-\d{2}-\d{2}$/

/** URL → list state. Unknown or invalid values fall back to the defaults. */
export function parseListQuery(query: Record<string, QueryValue>): {
  filters: EventFilters
  options: TableOptions
} {
  const page = Number(first(query.page))
  const perPage = Number(first(query.per_page))
  const sort = first(query.sort)
  const when = first(query.when)
  const from = first(query.from)
  const to = first(query.to)

  return {
    filters: {
      search: first(query.search),
      from: DAY.test(from) ? from : '',
      to: DAY.test(to) ? to : '',
      when: when === 'past' || when === 'upcoming' ? when : 'all',
    },
    options: {
      page: Number.isInteger(page) && page > 0 ? page : 1,
      itemsPerPage: PAGE_SIZES.includes(perPage) ? perPage : DEFAULT_OPTIONS.itemsPerPage,
      sortBy: [
        {
          key: SORT_KEYS.find((key) => key === sort) ?? 'occurrence',
          order: first(query.direction) === 'desc' ? 'desc' : 'asc',
        },
      ],
    },
  }
}

/** List state → URL. Default values are left out to keep the address short. */
export function toListQuery(filters: EventFilters, options: TableOptions): Record<string, string> {
  const params = buildListParams({ ...filters, from: '', to: '' }, options)
  const query: Record<string, string> = {}

  if (params.page !== 1) query.page = String(params.page)
  if (params.per_page !== DEFAULT_OPTIONS.itemsPerPage) query.per_page = String(params.per_page)
  if (params.sort !== 'occurrence') query.sort = params.sort
  if (params.direction !== 'asc') query.direction = params.direction
  if (params.search) query.search = params.search
  // Local days stay as typed (2026-12-20); the UTC conversion happens only towards the API.
  if (filters.from) query.from = filters.from
  if (filters.to) query.to = filters.to
  if (params.when) query.when = params.when

  return query
}

export function sameQuery(a: Record<string, QueryValue>, b: Record<string, QueryValue>): boolean {
  const keys = new Set([...Object.keys(a), ...Object.keys(b)])
  return [...keys].every((key) => first(a[key]) === first(b[key]))
}
