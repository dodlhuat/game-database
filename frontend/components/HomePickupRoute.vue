<template>
  <section
    id="abholung"
    ref="rootRef"
    class="pickup-route"
    :class="{ 'pickup-route--play': playing }"
    aria-labelledby="pickup-route-title"
  >
    <div class="pickup-route__inner">
      <header class="pickup-route__header">
        <p class="pickup-route__eyebrow">{{ $t('pages.home.pickup_eyebrow') }}</p>
        <h2 id="pickup-route-title" class="pickup-route__title">
          {{ $t('pages.home.pickup_title') }}
        </h2>
        <p class="pickup-route__sub">{{ $t('pages.home.pickup_sub') }}</p>
      </header>

      <ol class="route">
        <!-- 01 · Pick-up-Station: the main way, open every day -->
        <li class="stop stop--main" style="--i: 0">
          <p class="stop__city">{{ $t('pages.home.pickup_city_stp') }}</p>
          <div class="stop__track" aria-hidden="true">
            <span class="stop__dot" />
            <span class="stop__line" />
          </div>
          <article class="stop__card">
            <div class="stop__head">
              <h3 class="stop__title">
                <span class="stop__num">01</span>
                {{ $t('pages.home.pickup_station_title') }}
              </h3>
              <span
                v-if="status"
                class="stop__badge"
                :class="status.open ? 'stop__badge--open' : 'stop__badge--closed'"
              >
                <span class="stop__badge-dot" aria-hidden="true" />
                {{ status.label }}
              </span>
            </div>
            <i18n-t
              keypath="pages.home.pickup_station_text"
              tag="p"
              class="stop__text"
              scope="global"
            >
              <template #shop>
                <strong class="stop__hl">{{ $t('pages.home.pickup_station_shop') }}</strong>
              </template>
            </i18n-t>

            <ul class="stop__facts">
              <li>
                <svg class="icon-svg" aria-hidden="true">
                  <use href="/svg-icons/icons.svg#schedule" />
                </svg>
                <span
                  ><strong>{{ $t('pages.home.pickup_station_hours') }}</strong></span
                >
              </li>
              <li>
                <svg class="icon-svg" aria-hidden="true">
                  <use href="/svg-icons/icons.svg#swap_horiz" />
                </svg>
                <span>{{ $t('pages.home.pickup_station_return') }}</span>
              </li>
            </ul>

            <div class="stop__address-row">
              <address class="stop__address">
                <svg class="icon-svg" aria-hidden="true">
                  <use href="/svg-icons/icons.svg#location_on" />
                </svg>
                <span>
                  {{ $t('pages.home.pickup_station_street') }}<br />
                  {{ $t('pages.home.pickup_station_city') }}
                </span>
              </address>
              <a
                class="stop__cta"
                :href="STATION_MAP_URL"
                target="_blank"
                rel="noopener noreferrer"
              >
                {{ $t('pages.home.pickup_route') }}
                <svg class="icon-svg" aria-hidden="true">
                  <use href="/svg-icons/icons.svg#north_east" />
                </svg>
              </a>
            </div>
          </article>
        </li>

        <!-- 02 · Personal handover: still being planned -->
        <li class="stop stop--planned" style="--i: 1">
          <p class="stop__city stop__city--blank" aria-hidden="true">&nbsp;</p>
          <div class="stop__track" aria-hidden="true">
            <span class="stop__dot" />
            <span class="stop__line" />
          </div>
          <article class="stop__card">
            <div class="stop__head">
              <h3 class="stop__title">
                <span class="stop__num">02</span>
                {{ $t('pages.home.pickup_personal_title') }}
              </h3>
              <span class="stop__badge stop__badge--planned">
                {{ $t('pages.home.pickup_planned') }}
              </span>
            </div>
            <p class="stop__text">{{ $t('pages.home.pickup_personal_text') }}</p>
            <ul class="stop__facts">
              <li>
                <svg class="icon-svg" aria-hidden="true">
                  <use href="/svg-icons/icons.svg#church" />
                </svg>
                <span>{{ $t('pages.home.pickup_personal_place') }}</span>
              </li>
              <li>
                <svg class="icon-svg" aria-hidden="true">
                  <use href="/svg-icons/icons.svg#event_repeat" />
                </svg>
                <span>{{ $t('pages.home.pickup_personal_rhythm') }}</span>
              </li>
            </ul>
          </article>
        </li>

        <!-- Landesklinikum Mauer: a branch line, staff only -->
        <li class="stop stop--branch" style="--i: 2">
          <p class="stop__city">{{ $t('pages.home.pickup_city_mauer') }}</p>
          <div class="stop__track" aria-hidden="true">
            <span class="stop__dot" />
            <span class="stop__line" />
          </div>
          <article class="stop__card">
            <h3 class="stop__title">{{ $t('pages.home.pickup_clinic_title') }}</h3>
            <span class="stop__badge stop__badge--staff">
              <svg class="icon-svg" aria-hidden="true">
                <use href="/svg-icons/icons.svg#badge" />
              </svg>
              {{ $t('pages.home.pickup_clinic_badge') }}
            </span>
            <p class="stop__text">{{ $t('pages.home.pickup_clinic_text') }}</p>
          </article>
        </li>
      </ol>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const { t } = useI18n()

const STATION_MAP_URL =
  'https://www.google.com/maps/search/?api=1&query=' +
  encodeURIComponent('Ganz Sche Regional, Weitern 3, 3107 St. Pölten')

// Self-service shop hours, local time in Austria
const OPENS_AT = 6
const CLOSES_AT = 21

const rootRef = ref<HTMLElement | null>(null)
const playing = ref(false)
const viennaHour = ref<number | null>(null)

/** Current hour (with fraction) in Vienna, whatever the visitor's own time zone. */
function readViennaHour(): number {
  const parts = new Intl.DateTimeFormat('de-AT', {
    timeZone: 'Europe/Vienna',
    hour: 'numeric',
    minute: 'numeric',
    hourCycle: 'h23',
  }).formatToParts(new Date())
  const get = (type: string) => Number(parts.find((p) => p.type === type)?.value ?? 0)
  return get('hour') + get('minute') / 60
}

const status = computed(() => {
  const h = viennaHour.value
  if (h === null) return null
  if (h >= OPENS_AT && h < CLOSES_AT) {
    return { open: true, label: t('pages.home.pickup_status_open', { h: CLOSES_AT }) }
  }
  const key = h < OPENS_AT ? 'pickup_status_today' : 'pickup_status_tomorrow'
  return { open: false, label: t(`pages.home.${key}`, { h: OPENS_AT }) }
})

let observer: IntersectionObserver | null = null
let clock: ReturnType<typeof setInterval> | null = null

onMounted(() => {
  viennaHour.value = readViennaHour()
  clock = setInterval(() => (viennaHour.value = readViennaHour()), 60_000)

  const el = rootRef.value
  if (!el || typeof IntersectionObserver === 'undefined') {
    playing.value = true
    return
  }
  observer = new IntersectionObserver(
    ([entry]) => {
      if (entry?.isIntersecting) {
        playing.value = true
        observer?.disconnect()
      }
    },
    { threshold: 0.2 }
  )
  observer.observe(el)
})

onBeforeUnmount(() => {
  observer?.disconnect()
  if (clock) clearInterval(clock)
})
</script>

<style lang="scss" scoped>
$ease: cubic-bezier(0.16, 1, 0.3, 1);
$amber: var(--accent-color);
$amber-soft: color-mix(in srgb, var(--accent-color) 45%, transparent);
$dot: 18px;
// Three columns only where every card gets enough room; below, the route runs vertically
$desktop: 1100px;

.pickup-route {
  position: relative;
  overflow: hidden;
  background: var(--background);
  padding: 5rem 1.5rem 5rem;
  scroll-margin-top: 64px;

  // A faint dotted "map" behind the route
  &::before {
    content: '';
    position: absolute;
    inset: 0;
    background-image: radial-gradient(
      circle,
      color-mix(in srgb, var(--primary-text) 6%, transparent) 1px,
      transparent 1px
    );
    background-size: 24px 24px;
    mask-image: radial-gradient(ellipse 70% 60% at 30% 55%, black 20%, transparent 100%);
    pointer-events: none;
  }

  &__inner {
    position: relative;
    max-width: 1100px;
    margin: 0 auto;
  }

  &__header {
    max-width: 560px;
    margin-bottom: 3rem;
  }

  &__eyebrow {
    font-size: 0.78rem;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: $amber;
    margin-bottom: 0.75rem;
  }

  &__title {
    font-size: clamp(1.9rem, 4.5vw, 2.9rem);
    font-weight: 800;
    letter-spacing: -0.035em;
    line-height: 1.1;
    color: var(--primary-text);
    margin-bottom: 0.75rem;
  }

  &__sub {
    font-size: 1.05rem;
    line-height: 1.65;
    color: var(--secondary-text);
    padding-bottom: 0;
  }
}

// ─── Route ────────────────────────────────────────────────────────
.route {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: 0;
  max-width: 720px;

  @media (min-width: $desktop) {
    max-width: none;
    grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr) minmax(0, 1fr);
    column-gap: 1.5rem;
    align-items: start;
  }
}

.stop {
  margin: 0; // global list spacing would push later stops off the line
  display: grid;
  grid-template-columns: 2rem minmax(0, 1fr);
  grid-template-areas:
    'track city'
    'track card';
  column-gap: 1rem;

  @media (min-width: $desktop) {
    grid-template-columns: minmax(0, 1fr);
    grid-template-areas:
      'city'
      'track'
      'card';
  }

  // The Mauer branch sits a little apart from the St. Pölten stops
  &--branch {
    margin-top: 1.5rem;
    @media (min-width: $desktop) {
      margin-top: 0;
    }
  }

  // ── City label ──────────────────────────────────────────────
  &__city {
    grid-area: city;
    font-size: 0.8rem;
    font-weight: 800;
    letter-spacing: 0.16em;
    text-transform: uppercase;
    color: var(--secondary-text);
    line-height: 1.2;
    height: 1.2em;
    padding: 0;
    margin: 0 0 0.75rem;

    &--blank {
      display: none;
      @media (min-width: $desktop) {
        display: block;
      }
    }
  }

  // ── Track: dot plus the line leading to the next stop ───────
  &__track {
    grid-area: track;
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding-top: 1.4rem;

    @media (min-width: $desktop) {
      flex-direction: row;
      padding-top: 0;
      margin-bottom: 1.25rem;
      height: $dot + 6px;
    }
  }

  &__dot {
    position: relative;
    z-index: 1;
    flex: none;
    width: $dot;
    height: $dot;
    border-radius: 50%;
    border: 2px solid $amber;
    background: var(--background);
    transform: scale(0);
  }

  &__line {
    flex: 1;
    width: 2px;
    min-height: 2rem;
    margin: 6px 0;
    background: $amber;
    transform-origin: top;
    transform: scaleY(0);

    @media (min-width: $desktop) {
      width: auto;
      height: 2px;
      min-height: 0;
      margin: 0 6px;
      // Reach across the column gap to the next stop's dot
      margin-right: -1.5rem;
      transform-origin: left;
      transform: scaleX(0);
    }
  }

  &--main &__dot {
    background: $amber;
    box-shadow: 0 0 0 6px color-mix(in srgb, var(--accent-color) 18%, transparent);
  }

  &--planned &__line {
    // Dashed and fading out: the St. Pölten line ends here
    background: repeating-linear-gradient(to bottom, $amber-soft 0 6px, transparent 6px 12px);
    mask-image: linear-gradient(to bottom, black 40%, transparent);

    @media (min-width: $desktop) {
      background: repeating-linear-gradient(to right, $amber-soft 0 6px, transparent 6px 12px);
      mask-image: linear-gradient(to right, black 40%, transparent);
      margin-right: 0;
    }
  }

  &--branch &__dot {
    border-radius: 4px;
    width: $dot - 4px;
    height: $dot - 4px;
    border-color: $amber-soft;
  }

  &--branch &__line {
    background: repeating-linear-gradient(to bottom, $amber-soft 0 2px, transparent 2px 7px);
    mask-image: linear-gradient(to bottom, black, transparent);
    min-height: 1.5rem;

    @media (min-width: $desktop) {
      min-height: 0;
      background: repeating-linear-gradient(to right, $amber-soft 0 2px, transparent 2px 7px);
      mask-image: linear-gradient(to right, black, transparent);
      margin-right: 0;
    }
  }

  // ── Card ────────────────────────────────────────────────────
  &__card {
    grid-area: card;
    position: relative;
    overflow: hidden;
    margin-bottom: 1.25rem;
    padding: 1.4rem 1.4rem 1.5rem;
    border-radius: 18px;
    border: 1px solid var(--divider);
    background: color-mix(in srgb, var(--secondary-background) 50%, var(--background));
    opacity: 0;
    transform: translateY(18px);

    @media (min-width: $desktop) {
      margin-bottom: 0;
    }
  }

  &--main &__card {
    padding: 1.6rem 1.6rem 1.7rem;
    border-color: color-mix(in srgb, var(--accent-color) 35%, var(--divider));
    background:
      radial-gradient(
        120% 80% at 100% 0%,
        color-mix(in srgb, var(--accent-color) 12%, transparent),
        transparent 60%
      ),
      var(--background);
    box-shadow: 0 30px 60px -36px color-mix(in srgb, var(--accent-color) 45%, transparent);
  }

  &--planned &__card {
    background: transparent;
    border: 1.5px dashed color-mix(in srgb, var(--secondary-text) 40%, transparent);
  }

  &--branch &__card {
    padding: 1.2rem 1.25rem 1.3rem;
  }

  &__head {
    position: relative;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.6rem 1rem;
    margin-bottom: 0.85rem;
  }

  &__title {
    font-size: 1.3rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    line-height: 1.2;
    color: var(--primary-text);
    margin: 0;
  }

  &--main &__title {
    font-size: clamp(1.4rem, 3vw, 1.7rem);
  }

  &--branch &__title {
    font-size: 1.1rem;
    margin-bottom: 0.6rem;
  }

  &__num {
    color: $amber;
    font-variant-numeric: tabular-nums;
    margin-right: 0.35rem;
  }

  &--planned &__num {
    color: var(--secondary-text);
  }

  &__text {
    position: relative;
    font-size: 0.98rem;
    line-height: 1.65;
    color: var(--secondary-text);
    padding-bottom: 0;
    margin-bottom: 0;
  }

  &__hl {
    color: var(--primary-text);
    font-weight: 700;
  }

  // ── Badges ──────────────────────────────────────────────────
  &__badge {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.75rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    padding: 0.3rem 0.7rem;
    border-radius: 999px;
    white-space: nowrap;

    .icon-svg {
      width: 0.95rem;
      height: 0.95rem;
    }

    &--open {
      color: var(--success-text);
      background: var(--success-muted);
      border: 1px solid var(--success-border);
    }

    &--closed {
      color: var(--secondary-text);
      background: color-mix(in srgb, var(--primary-text) 5%, transparent);
      border: 1px solid var(--divider);
    }

    &--planned {
      color: $amber;
      border: 1px dashed $amber-soft;
      text-transform: uppercase;
      letter-spacing: 0.1em;
      font-size: 0.68rem;
    }

    &--staff {
      white-space: normal;
      color: var(--secondary-text);
      border: 1px solid var(--divider);
      margin-bottom: 0.75rem;
    }
  }

  &__badge-dot {
    position: relative;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
  }

  &__badge--open &__badge-dot::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: 50%;
    background: currentColor;
    animation: livePulse 2s ease-out infinite;
  }

  // ── Facts ───────────────────────────────────────────────────
  &__facts {
    position: relative;
    list-style: none;
    margin: 1.1rem 0 0;
    padding: 0;
    display: grid;
    gap: 0.55rem;

    li {
      display: flex;
      align-items: flex-start;
      gap: 0.6rem;
      font-size: 0.95rem;
      line-height: 1.45;
      color: var(--secondary-text);
    }

    strong {
      color: var(--primary-text);
    }

    .icon-svg {
      flex: none;
      width: 1.15rem;
      height: 1.15rem;
      margin-top: 0.1rem;
      color: $amber;
    }
  }

  &--planned &__facts .icon-svg {
    color: var(--secondary-text);
  }

  // ── Address + route ─────────────────────────────────────────
  &__address-row {
    position: relative;
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1rem;
    margin-top: 1.25rem;
    padding-top: 1.1rem;
    border-top: 1px solid var(--divider);
  }

  &__address {
    display: flex;
    gap: 0.6rem;
    font-style: normal;
    font-size: 0.95rem;
    line-height: 1.5;
    color: var(--primary-text);

    .icon-svg {
      flex: none;
      width: 1.15rem;
      height: 1.15rem;
      margin-top: 0.15rem;
      color: $amber;
    }
  }

  &__cta {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.55rem 1rem;
    border-radius: 999px;
    font-size: 0.9rem;
    font-weight: 700;
    text-decoration: none;
    color: var(--accent-color-text);
    background: linear-gradient(135deg, #e8a63a, var(--accent-color));
    transition:
      transform 0.2s $ease,
      box-shadow 0.2s;

    .icon-svg {
      width: 1rem;
      height: 1rem;
      transition: transform 0.2s $ease;
    }

    &:hover {
      transform: translateY(-1px);
      box-shadow: 0 10px 24px -10px color-mix(in srgb, var(--accent-color) 80%, transparent);

      .icon-svg {
        transform: translate(2px, -2px);
      }
    }

    &:focus-visible {
      outline: 2px solid $amber;
      outline-offset: 3px;
    }
  }
}

// ─── Entrance: the line draws itself, stop by stop ────────────────
.pickup-route--play {
  .stop__dot {
    animation: dotIn 0.45s cubic-bezier(0.34, 1.56, 0.64, 1) calc(0.2s + var(--i) * 0.45s) both;
  }

  .stop__line {
    animation: lineY 0.5s $ease calc(0.4s + var(--i) * 0.45s) both;
    @media (min-width: $desktop) {
      animation-name: lineX;
    }
  }

  .stop__card {
    animation: cardRise 0.7s $ease calc(0.3s + var(--i) * 0.45s) both;
  }
}

@keyframes dotIn {
  to {
    transform: scale(1);
  }
}

@keyframes lineY {
  to {
    transform: scaleY(1);
  }
}

@keyframes lineX {
  to {
    transform: scaleX(1);
  }
}

@keyframes cardRise {
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes livePulse {
  from {
    transform: scale(1);
    opacity: 0.7;
  }
  to {
    transform: scale(3);
    opacity: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .stop__dot,
  .stop__line,
  .stop__card {
    animation: none !important;
    opacity: 1 !important;
    transform: none !important;
  }
  .stop__badge-dot::after {
    animation: none !important;
  }
}
</style>
