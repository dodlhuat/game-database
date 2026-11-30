<template>
  <div class="upgrade-page">
    <section class="page-hero">
      <div class="page-hero__backdrop" aria-hidden="true">
        <div class="page-hero__glow" />
        <div class="page-hero__dots" />
      </div>
      <div class="page-hero__body">
        <p class="page-hero__eyebrow">{{ $t('pages.upgrade.membership') }}</p>
        <h1 class="page-hero__title">{{ $t('pages.upgrade.title') }}</h1>
        <p class="page-hero__sub">{{ $t('pages.upgrade.sub') }}</p>
      </div>
    </section>

    <div class="upgrade-content">
      <div class="upgrade-content__inner">
        <div v-if="auth.canBorrow" class="already-member">
          <div class="already-member__icon">✓</div>
          <h2 class="already-member__title">{{ $t('pages.upgrade.already_member') }}</h2>
          <p class="already-member__text">
            Deine Mitgliedschaft ist gültig bis
            <strong>{{ formatDate(auth.user?.membership_expires_at) }}</strong>.
          </p>
          <NuxtLink to="/dashboard" class="btn-secondary">Zum Dashboard</NuxtLink>
        </div>

        <div v-else-if="auth.isSupporter" class="already-member">
          <div class="already-member__icon">
            <svg class="icon-svg"><use href="/svg-icons/icons.svg#support" /></svg>
          </div>
          <h2 class="already-member__title">{{ $t('pages.upgrade.already_supporter_title') }}</h2>
          <p class="already-member__text">
            {{ $t('pages.upgrade.already_supporter_text') }}
            <strong>{{ formatDate(auth.user?.membership_expires_at) }}</strong>.
          </p>

          <PaymentsPausedNotice v-if="paymentsPaused" compact :text="$t('payments_paused.text')" />
          <div v-else class="activate-full-card">
            <h3 class="activate-full-card__title">{{ $t('pages.upgrade.activate_full_title') }}</h3>
            <p class="activate-full-card__text">
              {{ $t('pages.upgrade.activate_full_text', { bonus: pricing?.bonus_tokens ?? 20 }) }}
            </p>
            <div v-if="activateError" class="alert alert-error">{{ activateError }}</div>
            <UiButton :loading="activateLoading" @click="activateFull">{{
              $t('pages.upgrade.activate_full_btn')
            }}</UiButton>
            <p class="activate-full-card__note">{{ $t('pages.upgrade.activate_full_note') }}</p>
          </div>
        </div>

        <div v-else-if="auth.isMembershipExpired" class="already-member already-member--expired">
          <div class="already-member__icon">
            <svg class="icon-svg" aria-hidden="true">
              <use href="/svg-icons/icons.svg#lock" />
            </svg>
          </div>
          <h2 class="already-member__title">{{ $t('pages.upgrade.expired_title') }}</h2>
          <p class="already-member__text">
            {{
              $t('pages.upgrade.expired_text', {
                date: formatDate(auth.user?.membership_expires_at),
              })
            }}
          </p>
          <p class="already-member__blocked">{{ $t('pages.upgrade.expired_blocked') }}</p>
          <PaymentsPausedNotice
            v-if="paymentsPaused"
            compact
            :text="$t('payments_paused.renew_text')"
          />
          <template v-else>
            <div v-if="renewError" class="alert alert-error">{{ renewError }}</div>
            <UiButton :loading="renewLoading" :disabled="!pricing" @click="renew">{{
              $t('pages.upgrade.expired_btn', {
                price: pricing ? formatPrice(pricing.fee_cents) : '',
              })
            }}</UiButton>
          </template>
        </div>

        <div v-else class="upgrade-layout">
          <!-- Tier selector -->
          <div class="tier-selector">
            <p class="tier-selector__label">{{ $t('pages.upgrade.select_tier') }}</p>
            <div class="tier-cards">
              <button
                type="button"
                class="tier-card"
                :class="{ 'tier-card--active': tier === 'MEMBER' }"
                @click="tier = 'MEMBER'"
              >
                <span class="tier-card__icon"
                  ><svg class="icon-svg"><use href="/svg-icons/icons.svg#cases" /></svg
                ></span>
                <span class="tier-card__name">{{ $t('pages.upgrade.tier_member_name') }}</span>
                <span class="tier-card__tagline">{{
                  $t('pages.upgrade.tier_member_tagline')
                }}</span>
              </button>
              <button
                type="button"
                class="tier-card"
                :class="{ 'tier-card--active': tier === 'SUPPORTER' }"
                @click="tier = 'SUPPORTER'"
              >
                <span class="tier-card__icon"
                  ><svg class="icon-svg"><use href="/svg-icons/icons.svg#support" /></svg
                ></span>
                <span class="tier-card__name">{{ $t('pages.upgrade.tier_supporter_name') }}</span>
                <span class="tier-card__tagline">{{
                  $t('pages.upgrade.tier_supporter_tagline')
                }}</span>
              </button>
            </div>
          </div>

          <div class="upgrade-columns">
            <!-- Benefits -->
            <div class="benefits-panel">
              <h2 class="benefits-panel__title">{{ $t('pages.upgrade.benefits_title') }}</h2>

              <ul class="benefit-list">
                <template v-if="tier === 'MEMBER'">
                  <li class="benefit-list__item">
                    <span class="benefit-list__icon benefit-list__icon--token" aria-hidden="true"
                      >◈</span
                    >
                    <div>
                      {{
                        $t('pages.upgrade.tier_member_benefit_bonus', {
                          bonus: pricing?.bonus_tokens ?? 20,
                          value: formatPrice(pricing?.bonus_value_cents ?? 1000),
                          months: pricing?.bonus_valid_months ?? 12,
                        })
                      }}
                    </div>
                  </li>
                  <li class="benefit-list__item">
                    <span class="benefit-list__icon" aria-hidden="true">
                      <svg class="icon-svg"><use href="/svg-icons/icons.svg#article" /></svg>
                    </span>
                    <div>{{ $t('pages.upgrade.tier_member_benefit_access') }}</div>
                  </li>
                </template>
                <template v-else>
                  <li class="benefit-list__item">
                    <span class="benefit-list__icon" aria-hidden="true">
                      <svg class="icon-svg"><use href="/svg-icons/icons.svg#support" /></svg>
                    </span>
                    <div>{{ $t('pages.upgrade.tier_supporter_benefit_support') }}</div>
                  </li>
                  <li class="benefit-list__item">
                    <span class="benefit-list__icon" aria-hidden="true">
                      <svg class="icon-svg"><use href="/svg-icons/icons.svg#block" /></svg>
                    </span>
                    <div>{{ $t('pages.upgrade.tier_supporter_benefit_no_tokens') }}</div>
                  </li>
                  <li class="benefit-list__item">
                    <span class="benefit-list__icon" aria-hidden="true">
                      <svg class="icon-svg"><use href="/svg-icons/icons.svg#sync" /></svg>
                    </span>
                    <div>{{ $t('pages.upgrade.tier_supporter_benefit_upgrade') }}</div>
                  </li>
                </template>
                <li class="benefit-list__item">
                  <span class="benefit-list__icon" aria-hidden="true">
                    <svg class="icon-svg"><use href="/svg-icons/icons.svg#calendar_today" /></svg>
                  </span>
                  <div>{{ $t('pages.upgrade.benefit_events') }}</div>
                </li>
                <li class="benefit-list__item">
                  <span class="benefit-list__icon" aria-hidden="true">
                    <svg class="icon-svg"><use href="/svg-icons/icons.svg#mail" /></svg>
                  </span>
                  <div>{{ $t('pages.upgrade.benefit_newsletter') }}</div>
                </li>
                <li class="benefit-list__item">
                  <span class="benefit-list__icon" aria-hidden="true">
                    <svg class="icon-svg"><use href="/svg-icons/icons.svg#refresh" /></svg>
                  </span>
                  <div>{{ $t('pages.upgrade.benefit_duration') }}</div>
                </li>
              </ul>

              <p v-if="pricing" class="benefits-panel__note">
                {{ $t('pages.upgrade.payment_note', { price: formatPrice(pricing.fee_cents) }) }}
              </p>
            </div>

            <!-- Zahlungen pausiert: statt Formular der Hinweis -->
            <PaymentsPausedNotice
              v-if="paymentsPaused"
              class="upgrade-paused"
              :title="$t('payments_paused.title')"
              :text="$t('payments_paused.text')"
            />

            <!-- Form -->
            <div v-else class="upgrade-form">
              <h2 class="upgrade-form__title">{{ $t('pages.upgrade.form_title') }}</h2>
              <p class="upgrade-form__sub">{{ $t('pages.upgrade.form_sub') }}</p>

              <div v-if="error" class="alert alert-error">{{ error }}</div>

              <UiAddressFields
                v-model:street="street"
                v-model:postal-code="postalCode"
                v-model:city="city"
                :street-error="streetError"
                :postal-code-error="postalCodeError"
                :city-error="cityError"
              />

              <UiButton :loading="loading" :disabled="!pricing" @click="upgrade">{{
                (tier === 'MEMBER'
                  ? $t('pages.upgrade.submit_member')
                  : $t('pages.upgrade.submit_supporter')) +
                (pricing ? ` · ${formatPrice(pricing.fee_cents)}` : '')
              }}</UiButton>
            </div>
          </div>
        </div>
      </div>
    </div>

    <PaymentCheckoutModal
      :membership="checkout"
      @error="onCheckoutError"
      @close="checkout = null"
    />
    <PaymentCheckoutModal
      :membership="renewCheckout"
      @error="renewError = $event"
      @close="renewCheckout = null"
    />
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'

interface MembershipPricing {
  fee_cents: number
  currency: string
  bonus_tokens: number
  bonus_value_cents: number
  bonus_valid_months: number
}

definePageMeta({ middleware: ['auth'] })

const auth = useAuthStore()
const api = useApi()
const { t } = useI18n()
const loading = ref(false)
const error = ref('')
const street = ref('')
const postalCode = ref('')
const city = ref('')
const streetError = ref('')
const postalCodeError = ref('')
const cityError = ref('')
const tier = ref<'MEMBER' | 'SUPPORTER'>('MEMBER')
const pricing = ref<MembershipPricing | null>(null)
const checkout = ref<{
  type: 'MEMBER' | 'SUPPORTER'
  price_cents: number
  currency: string
  address: { street: string; postal_code: string; city: string }
} | null>(null)
const activateLoading = ref(false)
const activateError = ref('')
const { renewCheckout, renewError, renewLoading, renew } = useMembershipRenewal()
const paymentsPaused = usePaymentsPaused()

// Admins cannot become members
if (auth.isAdmin) {
  await navigateTo('/dashboard')
}

function formatDate(dateStr: string | null | undefined): string {
  if (!dateStr) return '—'
  return new Date(dateStr).toLocaleDateString('de-AT', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  })
}

onMounted(async () => {
  try {
    pricing.value = await api.get<MembershipPricing>('/membership/pricing')
  } catch {
    error.value = t('pages.upgrade.pricing_failed')
  }
})

function formatPrice(cents: number): string {
  return new Intl.NumberFormat('de-AT', {
    style: 'currency',
    currency: pricing.value?.currency ?? 'EUR',
  }).format(cents / 100)
}

function onCheckoutError(message: string) {
  error.value = message
}

function upgrade() {
  streetError.value = ''
  postalCodeError.value = ''
  cityError.value = ''
  error.value = ''

  if (!pricing.value) return

  if (!street.value.trim() || !/^\d{4}$/.test(postalCode.value) || !city.value.trim()) {
    error.value = t('pages.upgrade.address_incomplete')
    return
  }

  checkout.value = {
    type: tier.value,
    price_cents: pricing.value.fee_cents,
    currency: pricing.value.currency,
    address: { street: street.value, postal_code: postalCode.value, city: city.value },
  }
}

async function activateFull() {
  activateError.value = ''
  activateLoading.value = true
  try {
    const data = await api.post<{ user: typeof auth.user }>('/membership/activate-full')
    if (data.user) auth.setUser(data.user)
    await navigateTo('/dashboard')
  } catch (err: unknown) {
    const e = err as { message?: string }
    activateError.value = e.message ?? 'Ein Fehler ist aufgetreten.'
  } finally {
    activateLoading.value = false
  }
}
</script>

<style lang="scss" scoped>
$hero-bg: var(--background);
$nav-height: 64px;
$amber-glow: rgba(212, 146, 30, 0.15);
$hero-text: var(--primary-text);
$hero-muted: var(--secondary-text);
$surface: color-mix(in srgb, var(--primary-text) 4%, transparent);
$border: var(--divider);

.page-hero {
  position: relative;
  background: $hero-bg;
  padding: calc(#{$nav-height} + 1.75rem) 1.5rem 1.75rem;
  overflow: hidden;

  &__backdrop {
    position: absolute;
    inset: 0;
    pointer-events: none;
  }
  &__glow {
    position: absolute;
    width: 400px;
    height: 400px;
    top: -120px;
    right: -60px;
    border-radius: 50%;
    filter: blur(90px);
    background: $amber-glow;
  }
  &__dots {
    position: absolute;
    inset: 0;
    background-image: radial-gradient(circle, rgba(255, 255, 255, 0.04) 1px, transparent 1px);
    background-size: 24px 24px;
    mask-image: radial-gradient(ellipse 80% 100% at 70% 50%, black 20%, transparent 100%);
  }
  &__body {
    position: relative;
    z-index: 1;
    max-width: 1100px;
    margin: 0 auto;
  }
  &__eyebrow {
    font-size: 0.78rem;
    font-weight: 600;
    color: $amber;
    letter-spacing: 0.02em;
    margin-bottom: 0.4rem;
  }
  &__title {
    font-size: clamp(1.5rem, 3vw, 2.25rem);
    font-weight: 800;
    letter-spacing: -0.04em;
    color: $hero-text;
    margin: 0 0 0.5rem;
  }
  &__sub {
    font-size: 0.95rem;
    color: $hero-muted;
    margin: 0;
  }
}

.upgrade-content {
  background: $hero-bg;
  min-height: calc(100vh - 10rem);
  padding: 2.5rem 1.5rem 4rem;

  &__inner {
    max-width: 900px;
    margin: 0 auto;
  }
}

.already-member {
  text-align: center;
  padding: 3rem 2rem;
  background: $surface;
  border: 1px solid $border;
  border-radius: 16px;
  max-width: 480px;
  margin: 0 auto;

  &__icon {
    font-size: 3rem;
    color: $amber;
    margin-bottom: 1rem;
  }
  &__title {
    font-size: 1.5rem;
    font-weight: 700;
    color: $hero-text;
    margin-bottom: 0.5rem;
  }
  &__text {
    color: $hero-muted;
    margin-bottom: 1.5rem;
  }
  &__blocked {
    margin: -0.75rem 0 1.5rem;
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--error-text);
  }

  &--expired {
    border-color: var(--error-border);
    background:
      radial-gradient(120% 80% at 50% 0%, var(--error-muted), transparent 70%),
      #{$surface};
  }
  &--expired &__icon {
    display: inline-grid;
    place-items: center;
    width: 4rem;
    height: 4rem;
    margin-bottom: 1.25rem;
    border-radius: 50%;
    color: var(--error-text);
    background: var(--error-muted);
    border: 1px solid var(--error-border);
    .icon-svg {
      width: 1.75rem;
      height: 1.75rem;
    }
  }
}

.activate-full-card {
  background: rgba(212, 146, 30, 0.06);
  border: 1px solid rgba(212, 146, 30, 0.25);
  border-radius: 12px;
  padding: 1.5rem;
  text-align: left;

  &__title {
    font-size: 1rem;
    font-weight: 700;
    color: $hero-text;
    margin: 0 0 0.4rem;
  }
  &__text {
    font-size: 0.875rem;
    color: $hero-muted;
    margin: 0 0 1rem;
  }
  &__note {
    font-size: 0.78rem;
    color: color-mix(in srgb, var(--secondary-text) 80%, transparent);
    margin: 0.75rem 0 0;
  }
}

.upgrade-layout {
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
}

.tier-selector {
  &__label {
    font-size: 0.78rem;
    font-weight: 600;
    letter-spacing: 0.02em;
    color: color-mix(in srgb, var(--secondary-text) 80%, transparent);
    text-transform: uppercase;
    margin: 0 0 0.75rem;
  }
}

.tier-cards {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 1rem;

  @media (max-width: 680px) {
    grid-template-columns: 1fr;
  }
}

.tier-card {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.35rem;
  text-align: left;
  background: $surface;
  border: 1px solid $border;
  border-radius: 14px;
  padding: 1.25rem 1.35rem;
  cursor: pointer;
  font: inherit;
  color: inherit;
  transition:
    border-color 0.18s,
    background 0.18s,
    transform 0.18s;

  &:hover {
    border-color: rgba(212, 146, 30, 0.4);
    transform: translateY(-2px);
  }

  &__icon {
    color: $amber;
    font-size: 1.15rem;
    margin-bottom: 0.15rem;
  }
  &__name {
    font-size: 0.95rem;
    font-weight: 700;
    color: $hero-text;
  }
  &__tagline {
    font-size: 0.8rem;
    color: $hero-muted;
  }

  &--active {
    background: rgba(212, 146, 30, 0.08);
    border-color: $amber;

    .tier-card__icon {
      color: $amber;
    }
  }
}

.upgrade-columns {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 1.5rem;
  align-items: start;

  @media (max-width: 680px) {
    grid-template-columns: 1fr;
  }
}

.benefits-panel {
  background: $surface;
  border: 1px solid $border;
  border-radius: 16px;
  padding: 2rem;

  &__title {
    font-size: 1rem;
    font-weight: 700;
    color: $hero-text;
    margin-bottom: 1.5rem;
    letter-spacing: -0.02em;
  }

  &__note {
    font-size: 0.78rem;
    color: color-mix(in srgb, var(--secondary-text) 55%, transparent);
    margin-top: 1.5rem;
    text-align: center;
  }
}

.benefit-list {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 1rem;

  &__item {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
    color: $hero-muted;
    font-size: 0.9rem;
    line-height: 1.5;

    strong {
      color: $hero-text;
    }
  }

  &__icon {
    color: $amber;
    font-size: 1rem;
    margin-top: 0.1rem;
    flex-shrink: 0;
    width: 1.25rem;
    display: flex;
    align-items: center;
    justify-content: center;

    &--token {
      font-size: 0.85rem;
    }

    .icon {
      font-size: 1rem;
    }
  }
}

// Halbe Spalte: Münze über dem Text statt daneben
.upgrade-paused {
  grid-template-columns: 1fr;
  align-self: stretch;
  align-content: start;
}

.upgrade-form {
  background: $surface;
  border: 1px solid $border;
  border-radius: 16px;
  padding: 2rem;

  &__title {
    font-size: 1rem;
    font-weight: 700;
    color: $hero-text;
    margin-bottom: 0.3rem;
    letter-spacing: -0.02em;
  }

  &__sub {
    font-size: 0.85rem;
    color: $hero-muted;
    margin-bottom: 1.5rem;
  }

  :deep(.input-wrapper) {
    margin-bottom: 1.25rem;
  }
}

.btn-secondary {
  display: inline-block;
  padding: 0.6rem 1.25rem;
  border: 1px solid $border;
  border-radius: 8px;
  color: $hero-text;
  text-decoration: none;
  font-size: 0.875rem;
  font-weight: 500;
  transition: border-color 0.2s;

  &:hover {
    border-color: $amber;
  }
}
</style>
