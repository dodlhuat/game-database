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
  build()
})

onBeforeUnmount(() => {
  disposed = true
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
