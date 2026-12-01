import { describe, it, expect } from 'vitest'
import {
  bucketLabel,
  chartPoints,
  daysAgo,
  formatDiff,
  formatMoney,
  formatMoneyDiff,
  formatPercent,
  formatPeriod,
  formatSince,
  isoWeek,
  kpiDelta,
  parseDay,
  shares,
  sparklinePaths,
  sumSeries,
} from '~/utils/statistics'

describe('parseDay', () => {
  it('reads the day in local time, never the day before', () => {
    const d = parseDay('2026-06-01')
    expect([d.getFullYear(), d.getMonth(), d.getDate()]).toEqual([2026, 5, 1])
  })
})

describe('isoWeek', () => {
  it.each([
    ['2026-01-01', 1], // Thursday: week 1 holds the first Thursday
    ['2025-12-29', 1], // Monday of that same week, still in December
    ['2027-01-01', 53], // Friday: belongs to the last week of 2026
    ['2026-06-15', 25],
  ])('%s is week %i', (day, week) => {
    expect(isoWeek(parseDay(day))).toBe(week)
  })
})

describe('bucketLabel', () => {
  it('labels days, weeks and months', () => {
    expect(bucketLabel('2026-05-19', 'day')).toBe('19.5.')
    expect(bucketLabel('2026-06-15', 'week')).toBe('KW 25')
    expect(bucketLabel('2026-03-01', 'month')).toMatch(/^Mär 26$/)
  })

  it('turns a series into chart points', () => {
    expect(chartPoints([{ start: '2026-06-15', value: 3 }], 'week')).toEqual([
      { label: 'KW 25', value: 3 },
    ])
  })
})

describe('formatPeriod', () => {
  it('names the year once within a year', () => {
    expect(formatPeriod('2026-05-19', '2026-06-17')).toBe('19. Mai – 17. Juni 2026')
  })

  it('names both years across a new year', () => {
    expect(formatPeriod('2025-12-20', '2026-01-18')).toBe('20. Dezember 2025 – 18. Jänner 2026')
  })
})

describe('kpiDelta and formatDiff', () => {
  it('compares with the previous period', () => {
    expect(kpiDelta({ value: 42, previous: 35 })).toEqual({ diff: 7, direction: 'up' })
    expect(kpiDelta({ value: 30, previous: 35 })).toEqual({ diff: -5, direction: 'down' })
    expect(kpiDelta({ value: 35, previous: 35 })).toEqual({ diff: 0, direction: 'flat' })
  })

  it('has nothing to say without a previous period', () => {
    expect(kpiDelta({ value: 42, previous: null })).toBeNull()
  })

  it('writes signs the typographic way', () => {
    expect(formatDiff(7)).toBe('+7')
    // de-AT groups thousands with a narrow no-break space
    expect(formatDiff(-1200).replace(/\s/g, ' ')).toBe('−1 200')
    expect(formatDiff(0)).toBe('±0')
  })
})

describe('formatPercent', () => {
  it('rounds to whole percent and shows a dash for missing data', () => {
    expect(formatPercent(0.224).replace(/\s/g, ' ')).toBe('22 %')
    expect(formatPercent(null)).toBe('–')
  })
})

describe('formatSince and daysAgo', () => {
  const today = new Date(2026, 5, 17, 15, 30)

  it.each([
    ['2026-06-17', 'heute'],
    ['2026-06-10', 'vor 7 Tagen'],
    ['2026-05-20', 'vor 4 Wochen'],
    ['2025-12-17', 'vor 6 Monaten'],
    ['2023-06-01', 'vor 3 Jahren'],
  ])('%s → %s', (day, text) => {
    expect(formatSince(day, today)).toBe(text)
  })

  it('counts whole days regardless of the time of day', () => {
    expect(daysAgo('2026-06-10', today)).toBe(7)
  })
})

describe('sumSeries', () => {
  it('adds two series bucket by bucket', () => {
    const a = [
      { start: '2026-06-01', value: 1 },
      { start: '2026-06-08', value: 2 },
    ]
    const b = [
      { start: '2026-06-01', value: 3 },
      { start: '2026-06-08', value: 0 },
    ]
    expect(sumSeries(a, b)).toEqual([4, 2])
  })
})

describe('sparklinePaths', () => {
  it('spans the width and puts the maximum at the top', () => {
    const { line, area } = sparklinePaths([0, 5, 10], 300, 90)
    expect(line).toBe('M0 88 L150 45 L300 2')
    expect(area).toBe('M0 88 L150 45 L300 2 L300 90 L0 90 Z')
  })

  it('draws an all-zero series along the bottom', () => {
    expect(sparklinePaths([0, 0], 100, 40).line).toBe('M0 38 L100 38')
  })

  it('draws nothing without values', () => {
    expect(sparklinePaths([], 100, 40)).toEqual({ line: '', area: '' })
  })
})

describe('shares', () => {
  it('splits a whole into percent', () => {
    expect(shares([1, 1, 2])).toEqual([25, 25, 50])
  })

  it('stays at zero when there is nothing', () => {
    expect(shares([0, 0])).toEqual([0, 0])
  })
})

describe('formatMoney and formatMoneyDiff', () => {
  const plain = (s: string) => s.replace(/\s/g, ' ')

  it('drops the cents of whole euros and keeps them otherwise', () => {
    expect(plain(formatMoney(2400))).toBe('€ 24')
    expect(plain(formatMoney(2250))).toBe('€ 22,50')
    // de-AT groups money with a dot, unlike plain numbers (narrow space)
    expect(plain(formatMoney(123456))).toBe('€ 1.234,56')
  })

  it('signs a change', () => {
    expect(plain(formatMoneyDiff(2400))).toBe('+€ 24')
    expect(plain(formatMoneyDiff(-350))).toBe('−€ 3,50')
    expect(plain(formatMoneyDiff(0))).toBe('±€ 0')
  })
})
