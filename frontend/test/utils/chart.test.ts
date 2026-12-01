import { describe, it, expect } from 'vitest'
import { countAxisMax, labelStep } from '~/utils/chart'

describe('countAxisMax', () => {
  it.each([
    [1, 5], // ticks 0 1 2 3 4 5 instead of 0 0.2 … 1.1
    [5, 5],
    [6, 10],
    [12, 15],
    [37, 40],
    [180, 200],
    [999, 1000],
  ])('fits %i with whole-number ticks: %i', (max, axis) => {
    const top = countAxisMax(max)!
    expect(top).toBe(axis)
    expect(Number.isInteger(top / 5)).toBe(true)
    expect(top).toBeGreaterThanOrEqual(max)
  })

  it('leaves an empty axis to basix', () => {
    expect(countAxisMax(0)).toBeUndefined()
  })
})

describe('labelStep', () => {
  it('keeps every label when they fit', () => {
    expect(labelStep(60, 30)).toBe(1)
  })

  it('skips labels that would overlap', () => {
    expect(labelStep(20, 34)).toBe(3) // (34 + 8) / 20 → every third
  })

  it('shows everything when it cannot measure', () => {
    expect(labelStep(20, 0)).toBe(1)
    expect(labelStep(0, 30)).toBe(1)
  })
})
