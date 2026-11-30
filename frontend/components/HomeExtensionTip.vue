<template>
  <section
    v-if="weeks"
    ref="rootRef"
    class="ext-tip"
    :class="{ 'ext-tip--play': playing, 'ext-tip--done': done }"
    :style="timing"
  >
    <div class="ext-tip__inner">
      <!-- Visual: one calendar that grows from the loan period to the extended one -->
      <div class="ext-tip__visual" aria-hidden="true">
        <div class="ext-pill">
          <span class="ext-pill__rays ext-pill__rays--left"><i /><i /><i /></span>
          <span class="ext-pill__label">
            <span :key="shownWeeks" class="ext-pill__num">{{ shownWeeks }}</span>
            {{ $t('pages.home.ext_unit', shownWeeks) }}
          </span>
          <span class="ext-pill__rays ext-pill__rays--right"><i /><i /><i /></span>
        </div>

        <div class="ext-cal">
          <div class="ext-cal__rings">
            <span v-for="i in 6" :key="i" />
          </div>
          <div class="ext-cal__head">{{ monthName }}</div>
          <div class="ext-cal__days">
            <span v-for="day in days" :key="day">{{ day }}</span>
          </div>
          <div class="ext-cal__grid">
            <div v-for="row in rows" :key="row.index" class="ext-cal__week">
              <span v-for="c in 7" :key="c" class="ext-cal__cell" />
              <span
                v-if="row.kind"
                class="ext-cal__bar"
                :class="`ext-cal__bar--${row.kind}`"
                :style="{ '--delay': `${row.delay}s` }"
              />
            </div>
          </div>

          <div class="ext-stamp">
            <span class="ext-stamp__top">{{ $t('pages.home.ext_stamp_top') }}</span>
            <span class="ext-stamp__bottom">{{ $t('pages.home.ext_stamp_bottom') }}*</span>
          </div>
        </div>
      </div>

      <!-- Copy -->
      <div class="ext-tip__copy">
        <h2 class="ext-tip__title">{{ $t('pages.home.ext_title') }}</h2>
        <i18n-t keypath="pages.home.ext_text" tag="p" class="ext-tip__text" scope="global">
          <template #free>
            <strong class="ext-tip__hl">{{ $t('pages.home.ext_free') }}</strong>
          </template>
          <template #weeks>{{ weeksText(weeks.base) }}</template>
        </i18n-t>
        <i18n-t keypath="pages.home.ext_total" tag="p" class="ext-tip__text" scope="global">
          <template #weeks>
            <strong class="ext-tip__hl">{{ weeksText(weeks.total) }}</strong>
          </template>
        </i18n-t>
        <p class="ext-tip__footnote">
          <span class="ext-tip__star">*</span> {{ $t('pages.home.ext_footnote') }}
        </p>
      </div>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'

const { t } = useI18n()
const { fetchSettings } = useLoanSettings()

/** Loan period and the period with the free first extension, or null when there is none. */
const weeks = ref<{ base: number; total: number } | null>(null)

const rootRef = ref<HTMLElement | null>(null)
const playing = ref(false)
const done = ref(false)
const shownWeeks = ref(0)

const days = computed(() => t('pages.home.ext_days').split(','))
const monthName = new Date().toLocaleDateString('de-DE', { month: 'long' })

// Animation timeline (seconds), shared by the CSS delays and the counter
const BASE_START = 0.25
const BASE_STEP = 0.18
const EXTRA_STEP = 0.22

const stampAt = computed(() => BASE_START + (weeks.value?.base ?? 0) * BASE_STEP + 0.2)
const extraAt = computed(() => stampAt.value + 0.5)

const timing = computed(() => ({ '--stamp-delay': `${stampAt.value}s` }))

/** One calendar row per week, with an empty week before and at least one after. */
const rows = computed(() => {
  if (!weeks.value) return []
  const { base, total } = weeks.value
  const count = Math.max(5, total + 2)
  return Array.from({ length: count }, (_, index) => {
    const week = index - 1
    if (week < 0 || week >= total) return { index, kind: null, delay: 0 }
    if (week < base) return { index, kind: 'base', delay: BASE_START + week * BASE_STEP }
    return { index, kind: 'extra', delay: extraAt.value + (week - base) * EXTRA_STEP }
  })
})

function weeksText(n: number): string {
  const word = t('pages.home.ext_numbers').split(',')[n] ?? String(n)
  return t('pages.home.ext_weeks', { n: word }, n)
}

let observer: IntersectionObserver | null = null
const timers: ReturnType<typeof setTimeout>[] = []

function finish() {
  if (!weeks.value) return
  shownWeeks.value = weeks.value.total
  done.value = true
}

function play() {
  if (playing.value || !weeks.value) return
  playing.value = true
  const { base, total } = weeks.value

  if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
    finish()
    return
  }

  // Count up in step with the extra weeks filling in
  for (let w = base + 1; w <= total; w++) {
    const at = extraAt.value + (w - base - 1) * EXTRA_STEP + 0.3
    timers.push(
      setTimeout(() => {
        shownWeeks.value = w
        if (w === total) done.value = true
      }, at * 1000)
    )
  }
}

onMounted(async () => {
  try {
    const settings = await fetchSettings()
    const base = settings.loan_duration_weeks
    // The first extension is always free and adds one regular loan period
    if (base < 1 || settings.max_extensions < 1) return
    weeks.value = { base, total: base * 2 }
    shownWeeks.value = base
  } catch {
    return
  }

  await nextTick()
  const el = rootRef.value
  if (!el) return
  if (typeof IntersectionObserver === 'undefined') {
    play()
    return
  }
  observer = new IntersectionObserver(
    ([entry]) => {
      if (entry?.isIntersecting) {
        play()
        observer?.disconnect()
      }
    },
    { threshold: 0.35 }
  )
  observer.observe(el)
})

onBeforeUnmount(() => {
  observer?.disconnect()
  timers.forEach(clearTimeout)
})
</script>

<style lang="scss" scoped>
$ease: cubic-bezier(0.16, 1, 0.3, 1);
$amber: var(--accent-color);

.ext-tip {
  position: relative;
  overflow: hidden;
  background: var(--background);
  padding: 4rem 1.5rem 6rem;

  // Soft amber light behind the calendar
  &::before {
    content: '';
    position: absolute;
    width: 520px;
    height: 520px;
    left: 50%;
    top: 40%;
    transform: translate(-80%, -50%);
    border-radius: 50%;
    background: color-mix(in srgb, var(--accent-color) 14%, transparent);
    filter: blur(90px);
    pointer-events: none;
  }

  &__inner {
    position: relative;
    max-width: 1100px;
    margin: 0 auto;
    display: grid;
    gap: 3.5rem;
    align-items: center;

    @media (min-width: 820px) {
      grid-template-columns: minmax(0, 0.95fr) minmax(0, 1fr);
      gap: 5rem;
    }
  }

  &__visual {
    display: flex;
    flex-direction: column;
    align-items: center;
    width: min(100%, 380px);
    justify-self: center;
    padding: 0 1.5rem 1.5rem 0;
  }

  // ── Copy ────────────────────────────────────────────────────
  &__copy > * {
    opacity: 0;
    transform: translateY(18px);
  }

  &--play &__copy > * {
    animation: tipRise 0.7s $ease both;
    @for $i from 1 through 4 {
      &:nth-child(#{$i}) {
        animation-delay: #{0.1 + $i * 0.1}s;
      }
    }
  }

  &__title {
    font-size: clamp(1.9rem, 4.5vw, 2.9rem);
    font-weight: 800;
    letter-spacing: -0.035em;
    line-height: 1.1;
    color: var(--primary-text);
    margin-bottom: 1.5rem;
  }

  &__text {
    font-size: 1.1rem;
    line-height: 1.7;
    color: var(--secondary-text);
    max-width: 480px;
    padding-bottom: 0;
    margin-bottom: 1rem;
  }

  &__hl {
    color: $amber;
    font-weight: 700;
    white-space: nowrap;
  }

  &__footnote {
    margin-top: 1.75rem;
    padding: 0.55rem 0.9rem;
    display: inline-block;
    font-size: 0.85rem;
    color: var(--secondary-text);
    border-left: 2px solid $amber;
    background: color-mix(in srgb, var(--accent-color) 7%, transparent);
    border-radius: 0 8px 8px 0;
  }

  &__star {
    color: $amber;
    font-weight: 800;
  }
}

// ── Week counter pill ─────────────────────────────────────────
.ext-pill {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: center;
  gap: 0.6rem;
  margin-bottom: 1.4rem;

  &__label {
    display: inline-flex;
    align-items: baseline;
    gap: 0.4rem;
    padding: 0.45rem 1.4rem;
    border-radius: 999px;
    background: linear-gradient(135deg, #e8a63a, var(--accent-color));
    color: #1a1206;
    font-size: 1.35rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    box-shadow: 0 10px 30px -10px color-mix(in srgb, var(--accent-color) 70%, transparent);
  }

  &__num {
    display: inline-block;
    font-size: 1.7rem;
    font-variant-numeric: tabular-nums;
    animation: numPop 0.45s $ease;
  }

  // Little bursts on both sides, flashed once the count has reached its end
  &__rays {
    position: relative;
    width: 22px;
    height: 30px;
    opacity: 0;

    i {
      position: absolute;
      height: 3px;
      width: 13px;
      border-radius: 2px;
      background: $amber;
    }
    i:nth-child(1) {
      top: 3px;
      transform: rotate(-35deg);
    }
    i:nth-child(2) {
      top: 14px;
    }
    i:nth-child(3) {
      top: 25px;
      transform: rotate(35deg);
    }

    &--left i {
      right: 0;
    }
    &--right {
      transform: scaleX(-1);
      i {
        right: 0;
      }
    }
  }

  .ext-tip--done &__rays {
    animation: raysFlash 0.6s $ease both;
  }
}

// ── Calendar ──────────────────────────────────────────────────
.ext-cal {
  position: relative;
  width: 100%;
  padding: 0 1rem 1.1rem;
  border-radius: 20px;
  background: var(--secondary-background);
  border: 1px solid var(--divider);
  box-shadow:
    0 30px 60px -28px rgba(0, 0, 0, 0.7),
    0 0 0 1px color-mix(in srgb, var(--primary-text) 3%, transparent) inset;
  transform: rotate(-2.5deg);

  &__rings {
    position: absolute;
    top: -13px;
    left: 1.75rem;
    right: 1.75rem;
    display: flex;
    justify-content: space-between;

    span {
      width: 9px;
      height: 28px;
      border-radius: 5px;
      background: linear-gradient(90deg, #6f6a62, #d8d2c6 45%, #85807a);
      box-shadow: 0 2px 3px rgba(0, 0, 0, 0.4);
    }
  }

  &__head {
    margin: 0 -1rem 0.85rem;
    height: 64px;
    border-radius: 19px 19px 0 0;
    display: flex;
    align-items: flex-end;
    justify-content: center;
    padding-bottom: 0.7rem;
    background: color-mix(in srgb, var(--accent-color) 13%, var(--secondary-background));
    border-bottom: 1px solid var(--divider);
    font-size: 0.8rem;
    font-weight: 800;
    letter-spacing: 0.24em;
    text-transform: uppercase;
    color: var(--primary-text);
  }

  &__days {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    margin-bottom: 0.4rem;
    text-align: center;
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--secondary-text);
  }

  &__grid {
    border: 1px solid var(--divider);
    border-radius: 10px;
    overflow: hidden;
  }

  &__week {
    position: relative;
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    height: 34px;

    & + & {
      border-top: 1px solid var(--divider);
    }
  }

  &__cell + &__cell {
    border-left: 1px solid var(--divider);
  }

  &__bar {
    position: absolute;
    inset: 4px 3px;
    border-radius: 9px;
    border: 2px solid $amber;
    clip-path: inset(0 100% 0 0 round 9px);
    opacity: 0;

    &--base {
      border-color: color-mix(in srgb, var(--accent-color) 55%, transparent);
      background: color-mix(in srgb, var(--accent-color) 13%, transparent);
    }

    &--extra {
      overflow: hidden;
      background: color-mix(in srgb, var(--accent-color) 45%, transparent);
      box-shadow: 0 0 18px -4px color-mix(in srgb, var(--accent-color) 80%, transparent);

      // A glint running over the new weeks right after they land
      &::after {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(
          100deg,
          transparent 30%,
          rgba(255, 255, 255, 0.45) 50%,
          transparent 70%
        );
        transform: translateX(-120%);
      }
    }

    .ext-tip--play & {
      animation: barGrow 0.55s $ease var(--delay) both;
    }
    .ext-tip--play &--extra::after {
      animation: glint 0.9s ease-out calc(var(--delay) + 0.4s) both;
    }
  }
}

// ── "gratis Verlängerung" stamp, overlapping the calendar edge ─
.ext-stamp {
  position: absolute;
  right: -1.9rem;
  bottom: -1.3rem;
  z-index: 3;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 0.5rem 0.95rem 0.55rem;
  border: 2px solid $amber;
  border-radius: 12px;
  background: color-mix(in srgb, var(--background) 88%, transparent);
  backdrop-filter: blur(6px);
  color: $amber;
  line-height: 1.05;
  box-shadow: 0 14px 30px -14px rgba(0, 0, 0, 0.8);
  transform: rotate(9deg);
  opacity: 0;

  &__top {
    font-size: 1.35rem;
    font-weight: 900;
    letter-spacing: -0.02em;
  }

  &__bottom {
    font-size: 0.66rem;
    font-weight: 800;
    letter-spacing: 0.14em;
    text-transform: uppercase;
  }

  .ext-tip--play & {
    animation: stampIn 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) var(--stamp-delay) both;
  }
}

// ── Keyframes ─────────────────────────────────────────────────
@keyframes tipRise {
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes barGrow {
  from {
    opacity: 1;
    clip-path: inset(0 100% 0 0 round 9px);
  }
  to {
    opacity: 1;
    clip-path: inset(0 0 0 0 round 9px);
  }
}

@keyframes glint {
  to {
    transform: translateX(120%);
  }
}

@keyframes stampIn {
  from {
    opacity: 0;
    transform: scale(1.9) rotate(-12deg);
  }
  to {
    opacity: 1;
    transform: scale(1) rotate(9deg);
  }
}

@keyframes numPop {
  from {
    transform: translateY(40%) scale(0.6);
    opacity: 0;
  }
}

@keyframes raysFlash {
  0% {
    opacity: 0;
    transform: scale(0.4);
  }
  60% {
    opacity: 1;
  }
  100% {
    opacity: 1;
    transform: scale(1);
  }
}

.ext-pill__rays--right {
  // keep the mirror while the flash animation scales
  .ext-tip--done & {
    animation-name: raysFlashMirror;
  }
}

@keyframes raysFlashMirror {
  0% {
    opacity: 0;
    transform: scaleX(-1) scale(0.4);
  }
  60% {
    opacity: 1;
  }
  100% {
    opacity: 1;
    transform: scaleX(-1) scale(1);
  }
}

@media (prefers-reduced-motion: reduce) {
  .ext-tip .ext-tip__copy > *,
  .ext-cal__bar,
  .ext-stamp,
  .ext-pill__rays {
    animation: none !important;
    opacity: 1 !important;
  }
  .ext-cal__bar {
    clip-path: none !important;
  }
  .ext-tip__copy > * {
    transform: none !important;
  }
  .ext-stamp {
    transform: rotate(9deg) !important;
  }
  .ext-pill__rays--right {
    transform: scaleX(-1) !important;
  }
  .ext-pill__num {
    animation: none;
  }
}
</style>
