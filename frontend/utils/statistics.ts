import type { StatisticsBucket, StatisticsKpi, StatisticsPoint } from '~/composables/useAdmin'

const LOCALE = 'de-AT'

/** 'YYYY-MM-DD' as a local date, so no timezone shifts it to the day before. */
export function parseDay(day: string): Date {
  const [y, m, d] = day.split('-').map(Number)
  return new Date(y!, m! - 1, d!)
}

/** ISO 8601 week number (weeks start on Monday, week 1 holds the first Thursday). */
export function isoWeek(date: Date): number {
  const d = new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()))
  const weekday = d.getUTCDay() || 7
  d.setUTCDate(d.getUTCDate() + 4 - weekday)
  const yearStart = new Date(Date.UTC(d.getUTCFullYear(), 0, 1))
  return Math.ceil(((d.getTime() - yearStart.getTime()) / 86_400_000 + 1) / 7)
}

/** Short axis label for a bucket: "19.5.", "KW 21" or "Mai 26". */
export function bucketLabel(start: string, bucket: StatisticsBucket): string {
  const date = parseDay(start)
  if (bucket === 'week') return `KW ${isoWeek(date)}`
  if (bucket === 'month') {
    const month = date.toLocaleDateString(LOCALE, { month: 'short' }).replace('.', '')
    return `${month} ${String(date.getFullYear()).slice(2)}`
  }
  return `${date.getDate()}.${date.getMonth() + 1}.`
}

/** A time series as basix chart points. */
export function chartPoints(points: StatisticsPoint[], bucket: StatisticsBucket) {
  return points.map((p) => ({ label: bucketLabel(p.start, bucket), value: p.value }))
}

/** "19. Mai – 17. Juni 2026"; the first year only shows when it differs. */
export function formatPeriod(from: string, to: string): string {
  const a = parseDay(from)
  const b = parseDay(to)
  const end = b.toLocaleDateString(LOCALE, { day: 'numeric', month: 'long', year: 'numeric' })
  const start = a.toLocaleDateString(LOCALE, {
    day: 'numeric',
    month: 'long',
    ...(a.getFullYear() !== b.getFullYear() ? { year: 'numeric' } : {}),
  })
  return `${start} – ${end}`
}

export function formatCount(value: number): string {
  return value.toLocaleString(LOCALE)
}

/** 0.224 → "22 %"; null stays a dash, since there was nothing to measure. */
export function formatPercent(ratio: number | null): string {
  if (ratio === null) return '–'
  return ratio.toLocaleString(LOCALE, { style: 'percent', maximumFractionDigits: 0 })
}

export function formatDecimal(value: number | null, digits = 1): string {
  if (value === null) return '–'
  return value.toLocaleString(LOCALE, {
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
  })
}

export interface KpiDelta {
  diff: number
  direction: 'up' | 'down' | 'flat'
}

/** Change against the previous period; null when there is nothing to compare. */
export function kpiDelta(kpi: StatisticsKpi): KpiDelta | null {
  if (kpi.value === null || kpi.previous === null) return null
  const diff = kpi.value - kpi.previous
  return { diff, direction: diff > 0 ? 'up' : diff < 0 ? 'down' : 'flat' }
}

/** "+7", "−3", "±0" with a real minus sign. */
export function formatDiff(diff: number): string {
  if (diff === 0) return '±0'
  return `${diff > 0 ? '+' : '−'}${formatCount(Math.abs(diff))}`
}

/** "vor 3 Wochen" — coarse on purpose, it only has to tell recent from old. */
export function formatSince(day: string, today: Date = new Date()): string {
  const days = Math.max(
    0,
    Math.round((startOfDay(today).getTime() - parseDay(day).getTime()) / 86_400_000)
  )
  const rtf = new Intl.RelativeTimeFormat(LOCALE, { numeric: 'auto' })
  if (days < 14) return rtf.format(-days, 'day')
  if (days < 60) return rtf.format(-Math.round(days / 7), 'week')
  if (days < 730) return rtf.format(-Math.round(days / 30.44), 'month')
  return rtf.format(-Math.round(days / 365.25), 'year')
}

/** Whole days between a 'YYYY-MM-DD' day and today. */
export function daysAgo(day: string, today: Date = new Date()): number {
  return Math.round((startOfDay(today).getTime() - parseDay(day).getTime()) / 86_400_000)
}

function startOfDay(date: Date): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate())
}

/**
 * Sums two equally bucketed series point by point (single + package loans).
 */
export function sumSeries(a: StatisticsPoint[], b: StatisticsPoint[]): number[] {
  return a.map((p, i) => p.value + (b[i]?.value ?? 0))
}

/**
 * SVG paths for a sparkline across a width × height box: the line and the
 * area under it. A flat or single-value series is drawn along the bottom.
 */
export function sparklinePaths(
  values: number[],
  width: number,
  height: number
): { line: string; area: string } {
  if (values.length === 0) return { line: '', area: '' }
  const max = Math.max(...values)
  const pad = 2 // keep the stroke inside the box
  const step = values.length > 1 ? width / (values.length - 1) : 0
  const points = values.map((v, i) => {
    const x = values.length > 1 ? i * step : width / 2
    const y = max === 0 ? height - pad : height - pad - (v / max) * (height - pad * 2)
    return [round(x), round(y)] as const
  })
  const line = points.map(([x, y], i) => `${i === 0 ? 'M' : 'L'}${x} ${y}`).join(' ')
  const first = points[0]!
  const last = points[points.length - 1]!
  return { line, area: `${line} L${last[0]} ${height} L${first[0]} ${height} Z` }
}

function round(n: number): number {
  return Math.round(n * 10) / 10
}

/** Shares of a whole in percent, for stacked bars; all zero when empty. */
export function shares(values: number[]): number[] {
  const total = values.reduce((sum, v) => sum + v, 0)
  return values.map((v) => (total === 0 ? 0 : (v / total) * 100))
}

/** 2400 → "€ 24", 2250 → "€ 22,50" (de-AT puts the sign in front). */
export function formatMoney(cents: number): string {
  const whole = cents % 100 === 0
  return (cents / 100).toLocaleString(LOCALE, {
    style: 'currency',
    currency: 'EUR',
    minimumFractionDigits: whole ? 0 : 2,
    maximumFractionDigits: whole ? 0 : 2,
  })
}

/** "+€ 24", "−€ 3,50", "±€ 0" for a change in cents. */
export function formatMoneyDiff(cents: number): string {
  if (cents === 0) return `±${formatMoney(0)}`
  return `${cents > 0 ? '+' : '−'}${formatMoney(Math.abs(cents))}`
}
