import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest'
import {
  buildListParams,
  parseListQuery,
  sameQuery,
  toListQuery,
  type EventFilters,
  type TableOptions,
} from '../query'
import { localDayEndUtc, localDayStartUtc, localInputToUtc } from '../dates'

const noFilters: EventFilters = { search: '', from: '', to: '', when: 'all' }
const defaults: TableOptions = {
  page: 1,
  itemsPerPage: 20,
  sortBy: [{ key: 'occurrence', order: 'asc' }],
}

describe('dates (Europe/Budapest)', () => {
  beforeAll(() => {
    vi.stubEnv('TZ', 'Europe/Budapest')
  })
  afterAll(() => {
    vi.unstubAllEnvs()
  })

  it('reads datetime-local input as local time', () => {
    expect(localInputToUtc('2026-12-20T10:30')).toBe('2026-12-20T09:30:00.000Z')
  })

  it('turns local days into inclusive UTC bounds', () => {
    expect(localDayStartUtc('2026-12-05')).toBe('2026-12-04T23:00:00.000Z')
    expect(localDayEndUtc('2026-12-05')).toBe('2026-12-05T22:59:59.999Z')
  })

  it('follows daylight saving time', () => {
    expect(localDayStartUtc('2026-07-01')).toBe('2026-06-30T22:00:00.000Z')
  })
})

describe('buildListParams', () => {
  it('sends only paging and sorting without filters', () => {
    expect(buildListParams(noFilters, defaults)).toEqual({
      page: 1,
      per_page: 20,
      sort: 'occurrence',
      direction: 'asc',
    })
  })

  it('maps filters and sorting', () => {
    const params = buildListParams(
      { search: '  dentist ', from: '2026-12-01', to: '', when: 'upcoming' },
      { page: 2, itemsPerPage: 50, sortBy: [{ key: 'title', order: 'desc' }] },
    )
    expect(params).toMatchObject({
      page: 2,
      per_page: 50,
      sort: 'title',
      direction: 'desc',
      search: 'dentist',
      when: 'upcoming',
    })
    expect(params.from).toBeDefined()
    expect(params.to).toBeUndefined()
  })

  it('falls back to safe values for unknown sort keys and page sizes', () => {
    const params = buildListParams(noFilters, {
      page: 1,
      itemsPerPage: 7,
      sortBy: [{ key: 'password' }],
    })
    expect(params).toMatchObject({ per_page: 20, sort: 'occurrence', direction: 'asc' })
  })
})

describe('list state in the URL', () => {
  it('round-trips the full state', () => {
    const filters: EventFilters = {
      search: 'dentist',
      from: '2026-12-01',
      to: '2026-12-31',
      when: 'upcoming',
    }
    const options: TableOptions = {
      page: 3,
      itemsPerPage: 50,
      sortBy: [{ key: 'title', order: 'desc' }],
    }

    const query = toListQuery(filters, options)
    expect(query).toEqual({
      page: '3',
      per_page: '50',
      sort: 'title',
      direction: 'desc',
      search: 'dentist',
      from: '2026-12-01',
      to: '2026-12-31',
      when: 'upcoming',
    })
    expect(parseListQuery(query)).toEqual({ filters, options })
  })

  it('leaves defaults out of the URL', () => {
    expect(toListQuery(noFilters, defaults)).toEqual({})
  })

  it('ignores invalid values from an edited address', () => {
    const state = parseListQuery({
      page: '-2',
      per_page: '7',
      sort: 'password',
      when: 'soon',
      from: 'yesterday',
    })
    expect(state.options).toEqual(defaults)
    expect(state.filters).toEqual(noFilters)
  })

  it('compares queries by value', () => {
    expect(sameQuery({ page: '2' }, { page: ['2'] })).toBe(true)
    expect(sameQuery({ page: '2' }, {})).toBe(false)
  })
})
