<template>
  <section class="paused" :class="{ 'paused--compact': compact }" role="status">
    <div class="paused__slot" aria-hidden="true">
      <span class="paused__coin" />
    </div>
    <div class="paused__body">
      <p class="paused__eyebrow">
        <i class="paused__pulse" aria-hidden="true" />
        {{ $t('payments_paused.eyebrow') }}
      </p>
      <h2 v-if="title" class="paused__title">{{ title }}</h2>
      <p class="paused__text">{{ text }}</p>
      <slot />
    </div>
  </section>
</template>

<script setup lang="ts">
/**
 * Statt der Kauf-Optionen, solange Zahlungen pausiert sind (usePaymentsPaused).
 * Eine Münze, die über dem Schlitz schwebt, aber noch nicht hineinfällt.
 */
defineProps<{
  title?: string
  text: string
  compact?: boolean
}>()
</script>

<style lang="scss" scoped>
.paused {
  position: relative;
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 1.5rem;
  align-items: center;
  padding: 2rem;
  border: 1px solid color-mix(in srgb, var(--accent-color) 35%, transparent);
  border-radius: 18px;
  overflow: hidden;
  background:
    repeating-linear-gradient(
      -45deg,
      color-mix(in srgb, var(--accent-color) 6%, transparent) 0 10px,
      transparent 10px 20px
    ),
    color-mix(in srgb, var(--primary-text) 3%, transparent);
  animation: paused-in 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;

  &--compact {
    padding: 1.25rem 1.5rem;
    gap: 1.1rem;

    .paused__slot {
      width: 52px;
      height: 52px;
    }

    .paused__coin {
      width: 24px;
      height: 24px;
    }
  }

  &__slot {
    position: relative;
    width: 72px;
    height: 72px;
    border-radius: 16px;
    background: var(--background);
    border: 1px solid var(--divider);
    display: grid;
    place-items: center;

    // the slot itself
    &::after {
      content: '';
      position: absolute;
      bottom: 22%;
      width: 55%;
      height: 4px;
      border-radius: 4px;
      background: color-mix(in srgb, var(--primary-text) 25%, transparent);
    }
  }

  &__coin {
    width: 32px;
    height: 32px;
    margin-bottom: 18%;
    border-radius: 50%;
    background: radial-gradient(circle at 35% 30%, #f3c46a, var(--accent-color) 60%, #8a5a10);
    box-shadow: 0 6px 14px color-mix(in srgb, var(--accent-color) 35%, transparent);
    animation: coin-hover 2.8s ease-in-out infinite;
  }

  &__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    margin: 0 0 0.4rem;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--accent-color);
  }

  &__pulse {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--accent-color);
    animation: pulse 2s ease-out infinite;
  }

  &__title {
    margin: 0 0 0.5rem;
    font-size: clamp(1.2rem, 2.5vw, 1.5rem);
    line-height: 1.25;
    color: var(--primary-text);
  }

  &__text {
    margin: 0;
    max-width: 52ch;
    line-height: 1.6;
    color: var(--secondary-text);
  }

  @media (max-width: 520px) {
    grid-template-columns: 1fr;
    padding: 1.5rem;
  }
}

@keyframes paused-in {
  from {
    opacity: 0;
    transform: translateY(12px);
  }
}

@keyframes coin-hover {
  0%,
  100% {
    transform: translateY(-3px) rotateY(0deg);
  }
  50% {
    transform: translateY(3px) rotateY(180deg);
  }
}

@keyframes pulse {
  0% {
    box-shadow: 0 0 0 0 color-mix(in srgb, var(--accent-color) 60%, transparent);
  }
  100% {
    box-shadow: 0 0 0 8px transparent;
  }
}

@media (prefers-reduced-motion: reduce) {
  .paused,
  .paused__coin,
  .paused__pulse {
    animation: none;
  }
}
</style>
