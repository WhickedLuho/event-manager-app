// The API speaks UTC (ISO 8601); the user sees and types local time (D-44).

/** "2026-12-20T10:30" from a datetime-local input, read as local time → UTC ISO string. */
export function localInputToUtc(value: string): string {
  return new Date(value).toISOString()
}

/** Start of a local calendar day ("2026-12-20") as a UTC instant. */
export function localDayStartUtc(day: string): string {
  const [year, month, date] = day.split('-').map(Number)
  return new Date(year!, month! - 1, date!, 0, 0, 0, 0).toISOString()
}

/** End of a local calendar day, so the "to" day itself is included. */
export function localDayEndUtc(day: string): string {
  const [year, month, date] = day.split('-').map(Number)
  return new Date(year!, month! - 1, date!, 23, 59, 59, 999).toISOString()
}

export function formatDateTime(iso: string): string {
  return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(
    new Date(iso),
  )
}
