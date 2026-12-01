import { describe, it, expect, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import type { ChartSeries, ChartType } from '@dodlhuat/basix/js/chart'
import UiChart from '~/components/ui/Chart.vue'

// The real basix chart here (UiChart.test.ts mocks it): this is about
// what actually ends up on the page.
async function mountReal(props: { type: ChartType; series: ChartSeries[] }) {
  const w = await mountSuspended(UiChart, { props, attachTo: document.body })
  await flushPromises()
  // The first test also waits for the real module to load.
  await vi.waitFor(() => expect(w.classes()).toContain('chart'))
  return w
}

describe('UiChart with the real basix chart', () => {
  it('draws an svg with one point group per value', async () => {
    const w = await mountReal({
      type: 'line',
      series: [
        {
          name: 'Ausleihen',
          data: [
            { label: 'KW 23', value: 4 },
            { label: 'KW 24', value: 7 },
            { label: 'KW 25', value: 5 },
          ],
        },
      ],
    })

    expect(w.classes()).toContain('chart')
    expect(w.find('svg.chart-svg').exists()).toBe(true)
    expect(w.findAll('.chart-point-group')).toHaveLength(3)
    w.unmount()
  })

  it('shows the German empty state with the icon from the app sprite', async () => {
    const w = await mountReal({ type: 'column', series: [{ name: 'Ausleihen', data: [] }] })

    expect(w.text()).toContain('Keine Daten in diesem Zeitraum.')
    expect(w.find('use').attributes('href')).toBe('/svg-icons/icons.svg#bar_chart_off')
    w.unmount()
  })

  it('leaves an empty element behind on unmount', async () => {
    const w = await mountReal({
      type: 'bar',
      series: [{ name: 'A', data: [{ label: 'x', value: 1 }] }],
    })
    const el = w.element as HTMLElement

    w.unmount()

    expect(el.innerHTML).toBe('')
    expect(el.classList.contains('chart')).toBe(false)
  })
})
