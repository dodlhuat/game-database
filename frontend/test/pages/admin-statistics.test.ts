import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { useRouter } from '#app'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import AdminStatisticsPage from '~/pages/admin/statistics.vue'
import type { AdminStatistics, StatisticsRange } from '~/composables/useAdmin'

const getMock = vi.hoisted(() => vi.fn())
mockNuxtImport('useApi', () => {
  return () => ({ get: getMock, post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() })
})

const notifyMock = vi.hoisted(() => vi.fn())
mockNuxtImport('useDialogs', () => {
  return () => ({ confirmDialog: vi.fn(), notify: notifyMock })
})

// The chart itself is covered by the UiChart tests; here it only matters
// what the page hands it.
const charts: { label?: string; yMax?: number; series: { name: string; data: unknown[] }[] }[] = []
const ChartStub = defineComponent({
  props: [
    'type',
    'series',
    'label',
    'height',
    'stacked',
    'showLegend',
    'showGrid',
    'yMin',
    'yMax',
    'curve',
  ],
  setup(props) {
    charts.push(props as (typeof charts)[number])
    return () => h('div', { class: 'chart-stub', 'data-label': props.label })
  },
})

function statistics(range: StatisticsRange = '90d', overrides: Partial<AdminStatistics> = {}) {
  const base: AdminStatistics = {
    range,
    from: '2026-03-20',
    to: '2026-06-17',
    previous_from: range === 'all' ? null : '2025-12-20',
    previous_to: range === 'all' ? null : '2026-03-19',
    bucket: 'week',
    generated_at: '2026-06-17T10:05:00+00:00',
    kpis: {
      registrations: { value: 42, previous: range === 'all' ? null : 35 },
      loans: { value: 180, previous: range === 'all' ? null : 200 },
      active_members: { value: 210, previous: null },
      utilization: { value: 0.37, previous: null },
    },
    members: {
      registrations_series: [
        { start: '2026-06-08', value: 3 },
        { start: '2026-06-15', value: 5 },
      ],
      by_role: { USER: 80, SUPPORTER: 30, MEMBER: 100 },
      status: { PENDING: 4, ACTIVE: 210, SUSPENDED: 0, REJECTED: 3 },
      activity: { last_30d: 120, last_90d: 170, inactive: 40 },
      newsletter: { opted_in: 120, opt_in_rate: 0.571, sent: 2, recipients: 236 },
    },
    loans: {
      series: {
        single: [
          { start: '2026-06-08', value: 10 },
          { start: '2026-06-15', value: 12 },
        ],
        package: [
          { start: '2026-06-08', value: 2 },
          { start: '2026-06-15', value: 1 },
        ],
      },
      avg_duration_days: 16.4,
      extension_rate: 0.22,
      overdue_rate: 0.08,
      top_games: [
        { game_id: 1, title: 'Azul', slug: 'azul', count: 14 },
        { game_id: 2, title: 'Cascadia', slug: 'cascadia', count: 7 },
      ],
      shelf_warmers: [
        {
          game_id: 3,
          title: 'Nie Gespielt',
          slug: 'nie-gespielt',
          last_loan_at: null,
          added_at: '2024-01-01',
        },
        {
          game_id: 4,
          title: 'Neuzugang',
          slug: 'neuzugang',
          last_loan_at: null,
          added_at: '2026-06-10',
        },
        {
          game_id: 5,
          title: 'Verstaubt',
          slug: 'verstaubt',
          last_loan_at: '2025-06-01',
          added_at: '2024-01-01',
        },
      ],
      most_reserved: [{ game_id: 1, title: 'Azul', slug: 'azul', waiting: 2 }],
      by_location: [
        { location_id: 1, location: 'Ludothek', count: 60 },
        { location_id: null, location: null, count: 5 },
      ],
    },
    inventory: {
      games: { value: 48, added: 3, added_previous: range === 'all' ? null : 1 },
      copies: { value: 61, added: 4, added_previous: range === 'all' ? null : 0 },
      by_condition: { NEW: 10, VERY_GOOD: 20, GOOD: 25, REVIEW: 2, DAMAGED: 0, LOCKED: 4 },
      unavailable_games: {
        total: 4,
        games: [
          { game_id: 7, title: 'Ohne Exemplar', slug: 'ohne-exemplar', reason: 'NO_COPY' },
          { game_id: 8, title: 'In Prüfung', slug: 'in-pruefung', reason: 'REVIEW' },
        ],
      },
      damage_reports: { value: 3, previous: range === 'all' ? null : 5 },
      return_conditions: { GOOD: 30, WORN: 4, DAMAGED: 1, UNKNOWN: 0 },
      most_damaged: [
        { game_id: 9, title: 'Zerbrechlich', slug: 'zerbrechlich', count: 2 },
        { game_id: 1, title: 'Azul', slug: 'azul', count: 1 },
      ],
    },
  }
  return { ...base, ...overrides }
}

let wrapper: VueWrapper | null = null

async function mountPage(route = '/admin/statistics'): Promise<VueWrapper> {
  wrapper = await mountSuspended(AdminStatisticsPage, {
    route,
    global: { stubs: { UiChart: ChartStub } },
  })
  await flushPromises()
  return wrapper
}

function rangeCalls() {
  return getMock.mock.calls.map(
    ([, options]) => (options as { params: { range: string } }).params.range
  )
}

describe('admin/statistics.vue', () => {
  beforeEach(() => {
    // Signed in as an admin, so the auth and admin middleware let the route through.
    localStorage.setItem('auth_token', 'test-token')
    localStorage.setItem('auth_user', JSON.stringify({ id: 1, role: 'ADMIN' }))
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 5, 17, 12, 0))
    charts.length = 0
    getMock.mockReset()
    notifyMock.mockReset()
    getMock.mockImplementation((_path: string, options: { params: { range: StatisticsRange } }) =>
      Promise.resolve(statistics(options.params.range))
    )
  })

  afterEach(() => {
    wrapper?.unmount()
    wrapper = null
    vi.useRealTimers()
    localStorage.removeItem('auth_token')
    localStorage.removeItem('auth_user')
  })

  it('loads 90 days by default and shows the period with its comparison', async () => {
    const w = await mountPage()

    expect(getMock).toHaveBeenCalledWith('/admin/statistics', { params: { range: '90d' } })
    expect(w.find('.page-hero__range').text()).toBe('20. März – 17. Juni 2026')
    expect(w.find('.page-hero__compare').text()).toBe(
      'verglichen mit 20. Dezember 2025 – 19. März 2026'
    )
    expect(w.find('[role="radio"][aria-checked="true"]').text()).toBe('90 Tage')
  })

  it('leads with the loans and how they changed', async () => {
    const w = await mountPage()

    const lead = w.find('.lead')
    expect(lead.find('.lead__value').text()).toBe('180')
    expect(lead.find('.delta--down .delta__diff').text()).toBe('−20')
    expect(lead.find('.delta__prev').text()).toBe('vorher 200')
    expect(lead.find('.lead__spark-line').attributes('d')).toMatch(/^M0 /)
  })

  it('shows the snapshot figures without a comparison', async () => {
    const w = await mountPage()

    const kpis = w.findAll('.kpi')
    expect(kpis[0]!.find('.delta--up .delta__diff').text()).toBe('+7')
    expect(kpis[1]!.find('.kpi__value').text()).toBe('210')
    expect(kpis[2]!.find('.kpi__value').text().replace(/\s/g, ' ')).toBe('37 %')
    expect(kpis[2]!.find('[role="meter"]').attributes('aria-valuenow')).toBe('37')
  })

  it('starts with the range from the address', async () => {
    await mountPage('/admin/statistics?range=30d')

    expect(rangeCalls()).toEqual(['30d'])
  })

  it('ignores an unknown range in the address', async () => {
    await mountPage('/admin/statistics?range=7y')

    expect(rangeCalls()).toEqual(['90d'])
  })

  it('switches the range on click and keeps it in the address', async () => {
    const w = await mountPage()

    await w.findAll('[role="radio"]')[2]!.trigger('click')
    await flushPromises()

    expect(rangeCalls()).toEqual(['90d', '365d'])
    // The navigation runs through the async route middleware first.
    await vi.waitFor(() => expect(useRouter().currentRoute.value.query.range).toBe('365d'))
    expect(w.find('[role="radio"][aria-checked="true"]').text()).toBe('1 Jahr')
  })

  it('moves through the ranges with the arrow keys', async () => {
    const w = await mountPage()

    await w.find('[role="radiogroup"]').trigger('keydown', { key: 'ArrowRight' })
    await flushPromises()
    await w.find('[role="radiogroup"]').trigger('keydown', { key: 'ArrowRight' })
    await flushPromises()

    expect(rangeCalls()).toEqual(['90d', '365d', 'all'])
  })

  it('drops a slow answer that a newer range already replaced', async () => {
    const w = await mountPage()
    let finishSlow!: (v: AdminStatistics) => void
    getMock.mockImplementationOnce(() => new Promise((resolve) => (finishSlow = resolve)))

    await w.findAll('[role="radio"]')[0]!.trigger('click') // 30d, slow
    await w.findAll('[role="radio"]')[3]!.trigger('click') // all, fast
    await flushPromises()
    finishSlow(
      statistics('30d', { kpis: { ...statistics().kpis, loans: { value: 1, previous: 1 } } })
    )
    await flushPromises()

    expect(w.find('.page-hero__compare').text()).toBe('seit den ersten Daten')
    expect(w.find('.lead__value').text()).toBe('180')
    expect(w.find('.stats-body').classes()).not.toContain('is-refreshing')
  })

  it('shows no comparison where there is no previous period', async () => {
    const w = await mountPage('/admin/statistics?range=all')

    expect(w.find('.lead__value').text()).toBe('180')
    expect(w.find('.lead .delta').exists()).toBe(false)
    expect(w.find('.figures--ledger .delta').exists()).toBe(false)
  })

  it('offers a retry when the first load fails', async () => {
    getMock.mockRejectedValueOnce({ message: 'Serverfehler' })
    const w = await mountPage()

    expect(notifyMock).toHaveBeenCalledWith('Serverfehler', 'error')
    expect(w.find('.stats-error').exists()).toBe(true)

    await w.find('.stats-error button').trigger('click')
    await flushPromises()

    expect(w.find('.lead__value').text()).toBe('180')
  })

  it('keeps the shown range when switching fails', async () => {
    const w = await mountPage()
    getMock.mockRejectedValueOnce({ message: 'Serverfehler' })

    await w.findAll('[role="radio"]')[0]!.trigger('click')
    await flushPromises()

    expect(w.find('[role="radio"][aria-checked="true"]').text()).toBe('90 Tage')
  })

  it('hands the charts labelled, bucketed series', async () => {
    await mountPage()

    const loans = charts.find((c) => c.label === 'Ausleihen pro Woche')!
    expect(loans.series.map((s) => s.name)).toEqual(['Einzelspiele', 'Pakete'])
    expect(loans.series[0]!.data).toEqual([
      { label: 'KW 24', value: 10 },
      { label: 'KW 25', value: 12 },
    ])
    expect(charts.some((c) => c.label === 'Neuanmeldungen pro Woche')).toBe(true)

    const locations = charts.find((c) => c.label === 'Nach Abholort')!
    expect(locations.series[0]!.data).toEqual([
      { label: 'Ludothek', value: 60 },
      { label: 'Ohne Abholort', value: 5 },
    ])
  })

  it('gives counts whole-number axes that fit stacked columns', async () => {
    await mountPage()

    // single + package peak at 13 in one week → ticks of 3 up to 15
    expect(charts.find((c) => c.label === 'Ausleihen pro Woche')!.yMax).toBe(15)
    expect(charts.find((c) => c.label === 'Neuanmeldungen pro Woche')!.yMax).toBe(5)
  })

  it('hands basix no points when nothing happened, so it shows its empty state', async () => {
    const zero = (points: { start: string; value: number }[]) =>
      points.map((p) => ({ ...p, value: 0 }))
    const base = statistics()
    getMock.mockResolvedValueOnce(
      statistics('90d', {
        members: { ...base.members, registrations_series: zero(base.members.registrations_series) },
        loans: {
          ...base.loans,
          series: {
            single: zero(base.loans.series.single),
            package: zero(base.loans.series.package),
          },
        },
      })
    )
    const w = await mountPage()

    const loans = charts.find((c) => c.label === 'Ausleihen pro Woche')!
    expect(loans.series.map((s) => s.data)).toEqual([[], []])
    expect(loans.yMax).toBeUndefined()
    expect(charts.find((c) => c.label === 'Neuanmeldungen pro Woche')!.series[0]!.data).toEqual([])
    // no flat line along the bottom of the lead card either
    expect(w.find('.lead__spark').exists()).toBe(false)
  })

  it('splits members by role and recent activity', async () => {
    const w = await mountPage()

    const legends = w.findAll('.stack__legend').map((l) => l.text())
    expect(legends[0]).toContain('Mitglied100')
    expect(legends[1]).toContain('in 30 Tagen120')
    expect(legends[1]).toContain('31–90 Tage50')
    expect(legends[1]).toContain('länger oder nie40')
  })

  it('links waiting members, and only when there are any', async () => {
    const w = await mountPage()

    const links = w.findAll('.status-link[href^="/admin/users"]')
    expect(links).toHaveLength(1)
    expect(links[0]!.text()).toBe('4 warten auf Freischaltung')
    expect(links[0]!.attributes('href')).toBe('/admin/users?status=PENDING')
  })

  it('shows the newsletter reach and what went out', async () => {
    const w = await mountPage()

    const panel = w.find('.newsletter')
    const text = panel.text().replace(/\s/g, ' ')
    expect(text).toContain('57 %')
    expect(panel.find('[role="meter"]').attributes('aria-valuenow')).toBe('57')
    expect(text).toContain('120 Mitglieder wollen ihn bekommen')
    expect(text).toContain('2 Ausgaben an 236 Empfänger im Zeitraum')
    expect(panel.find('.status-link').attributes('href')).toBe('/admin/newsletters')
  })

  it('says when no newsletter went out', async () => {
    const base = statistics()
    getMock.mockResolvedValueOnce(
      statistics('90d', {
        members: {
          ...base.members,
          newsletter: { opted_in: 1, opt_in_rate: 0.5, sent: 0, recipients: 0 },
        },
      })
    )
    const w = await mountPage()

    const text = w.find('.newsletter').text()
    expect(text).toContain('1 Mitglied will ihn bekommen')
    expect(text).toContain('Im Zeitraum wurde kein Newsletter verschickt.')
  })

  it('ranks the top games and links them', async () => {
    const w = await mountPage()

    const items = w.findAll('.duel .rank__item')
    expect(items).toHaveLength(2)
    expect(items[0]!.find('a').attributes('href')).toBe('/games/azul')
    expect(items[0]!.find('.rank__value').text()).toBe('14 Ausleihen')
    expect(items[1]!.find('.rank__bar-fill').attributes('style')).toContain('scaleX(0.5)')
  })

  it('tells never-borrowed from long-forgotten shelf warmers and flags new games', async () => {
    const w = await mountPage()

    const metas = w.findAll('.dust__meta').map((m) => m.text())
    expect(metas[0]).toBe('noch nie verliehen')
    expect(metas[1]).toBe('noch nie verliehen · hinzugefügt vor 7 Tagen')
    expect(metas[2]).toBe('zuletzt vor 13 Monaten')
    expect(w.findAll('.dust__mark--never')).toHaveLength(2)
  })

  it('switches between top games and shelf warmers on phones', async () => {
    const w = await mountPage()

    expect(w.find('#duel-top').classes()).toContain('is-shown')
    await w.find('#duel-tab-shelf').trigger('click')

    expect(w.find('#duel-shelf').classes()).toContain('is-shown')
    expect(w.find('#duel-top').classes()).not.toContain('is-shown')
    expect(w.find('#duel-tab-shelf').attributes('aria-selected')).toBe('true')
  })

  it('shows waiting lists with the queue length', async () => {
    const w = await mountPage()

    expect(w.find('.queue__value').text()).toBe('2 warten')
    expect(w.findAll('.queue__dot')).toHaveLength(2)
  })

  describe('Bestand', () => {
    it('counts games, copies and damage reports with what is new', async () => {
      const w = await mountPage()

      const items = w.findAll('.figures--ledger .figures__item')
      expect(items.map((i) => i.find('dd').text())).toEqual(['48', '61', '3'])
      expect(items[0]!.find('.figures__sub').text()).toBe('+3 neu · vorher 1')
      expect(items[2]!.find('.delta--down .delta__diff').text()).toBe('−2')
    })

    it('leaves out the previous period for the whole time', async () => {
      const w = await mountPage('/admin/statistics?range=all')

      expect(w.find('.figures--ledger .figures__sub').text()).toBe('+3 neu')
    })

    it('splits copies by condition, without empty conditions, and links the review', async () => {
      const w = await mountPage()

      const panel = w.findAll('.panel').find((p) => p.text().startsWith('Zustand der Exemplare'))!
      const labels = panel.findAll('.stack__label').map((l) => l.text())
      expect(labels).toEqual(['Neuwertig', 'Sehr gut', 'Gut', 'Wird geprüft', 'Gesperrt'])
      const link = panel.find('.status-link')
      expect(link.text()).toBe('2 Exemplare warten auf Prüfung')
      expect(link.attributes('href')).toBe('/admin/copy-review')
    })

    it('shows how loans came back, or says there were no returns', async () => {
      let w = await mountPage()
      let panel = w.findAll('.panel').find((p) => p.text().startsWith('Zustand bei Rückgabe'))!
      expect(panel.findAll('.stack__label').map((l) => l.text())).toEqual([
        'Gut',
        'Abgenutzt',
        'Beschädigt',
      ])
      wrapper!.unmount()

      getMock.mockResolvedValueOnce(
        statistics('90d', {
          inventory: {
            ...statistics().inventory,
            return_conditions: { GOOD: 0, WORN: 0, DAMAGED: 0, UNKNOWN: 0 },
          },
        })
      )
      w = await mountPage()
      panel = w.findAll('.panel').find((p) => p.text().startsWith('Zustand bei Rückgabe'))!
      expect(panel.find('.panel__empty').text()).toBe('Keine Rückgaben in diesem Zeitraum.')
      expect(panel.find('.status-link').attributes('href')).toBe('/admin/damage-reports')
    })

    it('lists games nobody can borrow with the reason and how many more there are', async () => {
      const w = await mountPage()

      const panel = w.findAll('.panel').find((p) => p.text().startsWith('Nicht ausleihbar'))!
      expect(panel.find('.panel__count').text()).toBe('4')
      const items = panel.findAll('.blocked__item')
      expect(items.map((i) => i.find('.reason').text())).toEqual(['kein Exemplar', 'wird geprüft'])
      expect(items[1]!.find('.reason').classes()).toContain('reason--review')
      expect(items[0]!.find('a').attributes('href')).toBe('/games/ohne-exemplar')
      expect(panel.find('.panel__more').text()).toBe('und 2 weitere')
    })

    it('ranks the games with the most damage reports', async () => {
      const w = await mountPage()

      const items = w.findAll('.rank--damage .rank__item')
      expect(items.map((i) => i.find('.rank__value').text())).toEqual(['2 Meldungen', '1 Meldung'])
      expect(items[1]!.find('.rank__bar-fill').attributes('style')).toContain('scaleX(0.5)')
    })

    it('has friendly words when nothing is blocked or damaged', async () => {
      getMock.mockResolvedValueOnce(
        statistics('90d', {
          inventory: {
            ...statistics().inventory,
            unavailable_games: { total: 0, games: [] },
            most_damaged: [],
          },
        })
      )
      const w = await mountPage()

      expect(w.text()).toContain('Jedes aktive Spiel hat ein ausleihbares Exemplar.')
      expect(w.text()).toContain('Keine Schadensmeldungen in diesem Zeitraum.')
      expect(w.find('.panel__count').exists()).toBe(false)
    })
  })

  it('falls back to friendly texts when lists are empty', async () => {
    getMock.mockResolvedValueOnce(
      statistics('90d', {
        loans: {
          ...statistics().loans,
          top_games: [],
          shelf_warmers: [],
          most_reserved: [],
          by_location: [],
          avg_duration_days: null,
          extension_rate: null,
          overdue_rate: null,
        },
      })
    )
    const w = await mountPage()

    expect(w.text()).toContain('Gerade wartet niemand auf ein Spiel.')
    expect(w.findAll('.panel__empty').length).toBe(4)
    expect(w.findAll('.figures:not(.figures--ledger) dd').map((d) => d.text())).toEqual([
      '–',
      '–',
      '–',
    ])
  })
})
