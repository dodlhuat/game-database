<template>
  <div
    ref="containerRef"
    class="ui-chart"
    role="figure"
    :aria-label="label"
    :style="{ minHeight: `${height}px` }"
  />
</template>

<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount, watch } from 'vue'
import type {
  Chart as ChartClass,
  ChartCurve,
  ChartDataPoint,
  ChartOptions,
  ChartSeries,
  ChartType,
} from '@dodlhuat/basix/js/chart'

/**
 * Thin wrapper around the basix chart.
 *
 * Series colours come from `series[].color` or, per position, from the
 * CSS custom properties `--chart-color-1` … `--chart-color-8`. A parent
 * can override those through a class on <UiChart>, which lands on the
 * chart element and outranks basix's own `.chart` defaults.
 *
 * The chart draws no title: pages render their own headings and pass a
 * `label` for screen readers.
 *
 * basix renders into the root element itself, so the template must stay a
 * single, childless element (not even a comment beside it, which would
 * make it a fragment and drop the parent's class).
 */
interface Props {
  type: ChartType
  series: ChartSeries[]
  label?: string
  height?: number
  showLegend?: boolean
  showGrid?: boolean
  showDataLabels?: boolean
  animate?: boolean
  curve?: ChartCurve
  stacked?: boolean
  innerRadius?: number
  yMin?: number
  yMax?: number
  emptyMessage?: string
}

const props = withDefaults(defineProps<Props>(), {
  label: undefined,
  height: 280,
  showLegend: true,
  showGrid: true,
  showDataLabels: false,
  animate: true,
  curve: 'smooth',
  stacked: false,
  innerRadius: 0,
  yMin: undefined,
  yMax: undefined,
  emptyMessage: undefined,
})

const emit = defineEmits<{
  pointClick: [payload: { series: string; point: ChartDataPoint; index: number }]
}>()

const { t } = useI18n()
const containerRef = ref<HTMLElement | null>(null)

let ChartCtor: typeof ChartClass | null = null
let chart: ChartClass | null = null
let disposed = false
let labelObserver: MutationObserver | null = null

/**
 * basix prints every x-axis label, which overlaps on phones or with many
 * buckets. Hide all but every n-th one; the tooltips keep every label.
 * basix re-renders on resize, so this runs after each render.
 */
function thinXLabels() {
  const el = containerRef.value
  if (!el) return
  const labels = [
    ...el.querySelectorAll<SVGTextElement>('text.chart-axis-label[text-anchor="middle"]'),
  ]
  if (labels.length < 3) return
  const xs = labels.map((l) => Number(l.getAttribute('x')))
  const spacing = (xs[xs.length - 1]! - xs[0]!) / (labels.length - 1)
  const widest = Math.max(
    ...labels.map((l) =>
      typeof l.getComputedTextLength === 'function' ? l.getComputedTextLength() : 0
    )
  )
  const step = labelStep(spacing, widest)
  labels.forEach((l, i) => {
    l.style.visibility = i % step === 0 ? '' : 'hidden'
  })
}

/** Plain copies, so basix never holds on to Vue proxies. */
function plainSeries(): ChartSeries[] {
  return props.series.map((s) => ({
    name: s.name,
    ...(s.color ? { color: s.color } : {}),
    data: s.data.map((d) => ({ label: d.label, value: d.value })),
  }))
}

function options(): ChartOptions {
  return {
    type: props.type,
    series: plainSeries(),
    height: props.height,
    showLegend: props.showLegend,
    showGrid: props.showGrid,
    showDataLabels: props.showDataLabels,
    animate: props.animate,
    curve: props.curve,
    stacked: props.stacked,
    innerRadius: props.innerRadius,
    yMin: props.yMin,
    yMax: props.yMax,
    iconBasePath: '/svg-icons/',
    emptyMessage: props.emptyMessage ?? t('common.empty.no_chart_data'),
    onPointClick: (series, point, index) =>
      emit('pointClick', { series: series.name, point: { ...point }, index }),
  }
}

function build() {
  if (!ChartCtor || !containerRef.value) return
  chart?.destroy()
  chart = new ChartCtor(containerRef.value, options())
}

onMounted(async () => {
  const { Chart } = await import('@dodlhuat/basix/js/chart')
  // The component may have unmounted while the import was pending.
  if (disposed) return
  ChartCtor = Chart
  // basix swaps the container's children on every render; only that is
  // watched, so hiding labels below never triggers it again.
  if (containerRef.value) {
    labelObserver = new MutationObserver(thinXLabels)
    labelObserver.observe(containerRef.value, { childList: true })
  }
  build()
})

onBeforeUnmount(() => {
  disposed = true
  labelObserver?.disconnect()
  labelObserver = null
  chart?.destroy()
  chart = null
})

watch(
  () => props.series,
  () => chart?.update(plainSeries()),
  { deep: true }
)

watch(
  () => props.type,
  (type) => chart?.setType(type)
)

// Everything else is only read when basix builds the chart.
watch(
  () => [
    props.height,
    props.showLegend,
    props.showGrid,
    props.showDataLabels,
    props.animate,
    props.curve,
    props.stacked,
    props.innerRadius,
    props.yMin,
    props.yMax,
    props.emptyMessage,
  ],
  build
)
</script>
