import { describe, it, expect, beforeEach, vi } from 'vitest'
import { isProxy } from 'vue'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import UiChart from '~/components/ui/Chart.vue'

// A stand-in that records what the wrapper hands basix.
const basix = vi.hoisted(() => ({
  instances: [] as {
    el: HTMLElement
    opts: Record<string, unknown> & {
      series: unknown[]
      onPointClick: (s: { name: string }, p: { label: string; value: number }, i: number) => void
    }
    updates: unknown[][]
    types: string[]
    destroyed: boolean
  }[],
}))

vi.mock('@dodlhuat/basix/js/chart', () => ({
  Chart: class {
    record: (typeof basix.instances)[number]
    constructor(el: HTMLElement, opts: (typeof basix.instances)[number]['opts']) {
      this.record = { el, opts, updates: [], types: [], destroyed: false }
      basix.instances.push(this.record)
    }
    update(series: unknown[]) {
      this.record.updates.push(series)
    }
    setType(type: string) {
      this.record.types.push(type)
    }
    destroy() {
      this.record.destroyed = true
    }
  },
}))

const series = [
  {
    name: 'Einzel',
    data: [
      { label: 'KW 23', value: 4 },
      { label: 'KW 24', value: 7 },
    ],
  },
]

async function mountChart(props: Record<string, unknown> = {}) {
  const w = await mountSuspended(UiChart, { props: { type: 'line', series, ...props } })
  await flushPromises()
  return w
}

describe('UiChart', () => {
  beforeEach(() => {
    basix.instances.length = 0
  })

  it('builds the basix chart on its own element with plain data and German defaults', async () => {
    const w = await mountChart({ label: 'Ausleihen pro Woche' })

    expect(basix.instances).toHaveLength(1)
    const { el, opts } = basix.instances[0]!
    expect(el).toBe(w.element)
    expect(w.attributes('role')).toBe('figure')
    expect(w.attributes('aria-label')).toBe('Ausleihen pro Woche')
    expect(opts).toMatchObject({
      type: 'line',
      series,
      height: 280,
      showLegend: true,
      showGrid: true,
      curve: 'smooth',
      iconBasePath: '/svg-icons/',
      emptyMessage: 'Keine Daten in diesem Zeitraum.',
    })
    expect(isProxy(opts.series)).toBe(false)
    expect(isProxy(opts.series[0])).toBe(false)
  })

  it('passes a class from the parent onto the chart element, for colour overrides', async () => {
    await mountSuspended(UiChart, {
      props: { type: 'line', series },
      attrs: { class: 'loans-chart' },
    })
    await flushPromises()

    expect(basix.instances[0]!.el.classList.contains('loans-chart')).toBe(true)
  })

  it('hands new data to update() instead of rebuilding', async () => {
    const w = await mountChart()
    const next = [{ name: 'Einzel', data: [{ label: 'KW 25', value: 2 }] }]

    await w.setProps({ series: next })

    expect(basix.instances).toHaveLength(1)
    expect(basix.instances[0]!.updates).toEqual([next])
  })

  it('switches the type through setType()', async () => {
    const w = await mountChart()

    await w.setProps({ type: 'column' })

    expect(basix.instances).toHaveLength(1)
    expect(basix.instances[0]!.types).toEqual(['column'])
  })

  it('rebuilds when an option basix only reads once changes', async () => {
    const w = await mountChart()

    await w.setProps({ height: 180, stacked: true })

    expect(basix.instances).toHaveLength(2)
    expect(basix.instances[0]!.destroyed).toBe(true)
    expect(basix.instances[1]!.opts).toMatchObject({ height: 180, stacked: true })
  })

  it('emits point clicks with the series name', async () => {
    const w = await mountChart()

    basix.instances[0]!.opts.onPointClick({ name: 'Einzel' }, { label: 'KW 24', value: 7 }, 1)

    expect(w.emitted('pointClick')).toEqual([
      [{ series: 'Einzel', point: { label: 'KW 24', value: 7 }, index: 1 }],
    ])
  })

  it('destroys the chart on unmount', async () => {
    const w = await mountChart()

    w.unmount()

    expect(basix.instances[0]!.destroyed).toBe(true)
  })

  it('never builds a chart when unmounted before basix has loaded', async () => {
    const w = await mountSuspended(UiChart, { props: { type: 'line', series } })
    w.unmount()
    await flushPromises()

    expect(basix.instances).toHaveLength(0)
  })
})
