<template>
  <div class="admin-page stats-page">
    <!-- ── Hero ───────────────────────────────────────────────────── -->
    <section class="page-hero">
      <div class="page-hero__backdrop" aria-hidden="true">
        <div class="page-hero__glow" />
        <div class="page-hero__dots" />
      </div>
      <div class="page-hero__body">
        <AdminBreadcrumb :label="$t('admin.breadcrumb.statistics')" />
        <h1 class="page-hero__title">{{ $t('admin.statistics.title') }}</h1>
        <p v-if="stats" class="page-hero__period">
          <span class="page-hero__range">{{ formatPeriod(stats.from, stats.to) }}</span>
          <span class="page-hero__compare">{{ compareText }}</span>
        </p>
      </div>
    </section>

    <!-- ── Range switch (sticks below the nav) ────────────────────── -->
    <div class="range-bar">
      <div
        class="range-switch"
        role="radiogroup"
        :aria-label="$t('admin.statistics.range_label')"
        :style="{ '--active': rangeIndex }"
        @keydown="onRangeKey"
      >
        <span class="range-switch__thumb" aria-hidden="true" />
        <button
          v-for="r in RANGES"
          :key="r"
          type="button"
          role="radio"
          class="range-switch__option"
          :class="{ 'is-active': r === range }"
          :aria-checked="r === range"
          :tabindex="r === range ? 0 : -1"
          @click="selectRange(r)"
        >
          {{ $t(`admin.statistics.ranges.${r}`) }}
        </button>
      </div>
    </div>

    <div class="admin-content">
      <div class="admin-content__inner stats-grid">
        <!-- First load -->
        <div v-if="!stats && loading" class="stats-skeleton" aria-busy="true">
          <div class="skeleton stats-skeleton__lead" />
          <div class="stats-skeleton__row">
            <div v-for="n in 3" :key="n" class="skeleton stats-skeleton__kpi" />
          </div>
          <div class="skeleton stats-skeleton__chart" />
        </div>

        <!-- First load failed -->
        <div v-else-if="!stats" class="stats-error">
          <p>{{ $t('admin.errors.load') }}</p>
          <UiButton variant="secondary" @click="load(range)">
            {{ $t('admin.statistics.retry') }}
          </UiButton>
        </div>

        <template v-else>
          <div class="stats-body" :class="{ 'is-refreshing': loading }" :aria-busy="loading">
            <!-- ── Lead: loans with sparkline ──────────────────────── -->
            <article class="lead reveal" style="--i: 0">
              <!-- Keyed by range, so the reveal plays again on every switch. -->
              <svg
                v-if="spark.line"
                :key="range"
                class="lead__spark"
                viewBox="0 0 300 90"
                preserveAspectRatio="none"
                aria-hidden="true"
              >
                <defs>
                  <linearGradient id="lead-spark-fill" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="var(--accent-color)" stop-opacity="0.32" />
                    <stop offset="100%" stop-color="var(--accent-color)" stop-opacity="0" />
                  </linearGradient>
                </defs>
                <path class="lead__spark-area" :d="spark.area" />
                <path class="lead__spark-line" :d="spark.line" />
              </svg>

              <p class="lead__label">{{ $t('admin.statistics.kpi.loans') }}</p>
              <div class="lead__figure">
                <Transition name="tick" mode="out-in">
                  <span :key="stats.kpis.loans.value ?? 0" class="lead__value">
                    {{ formatCount(stats.kpis.loans.value ?? 0) }}
                  </span>
                </Transition>
                <DeltaChip :kpi="stats.kpis.loans" />
              </div>
              <p class="lead__hint">{{ $t('admin.statistics.kpi.loans_hint') }}</p>
            </article>

            <!-- ── Secondary KPIs ─────────────────────────────────── -->
            <div class="kpis reveal" style="--i: 1">
              <article class="kpi">
                <p class="kpi__label">{{ $t('admin.statistics.kpi.registrations') }}</p>
                <Transition name="tick" mode="out-in">
                  <p :key="stats.kpis.registrations.value ?? 0" class="kpi__value">
                    {{ formatCount(stats.kpis.registrations.value ?? 0) }}
                  </p>
                </Transition>
                <DeltaChip :kpi="stats.kpis.registrations" />
              </article>

              <article class="kpi">
                <p class="kpi__label">{{ $t('admin.statistics.kpi.active_members') }}</p>
                <Transition name="tick" mode="out-in">
                  <p :key="stats.kpis.active_members.value ?? 0" class="kpi__value">
                    {{ formatCount(stats.kpis.active_members.value ?? 0) }}
                  </p>
                </Transition>
                <p class="kpi__hint">{{ $t('admin.statistics.kpi.active_members_hint') }}</p>
              </article>

              <article class="kpi">
                <p class="kpi__label">{{ $t('admin.statistics.kpi.utilization') }}</p>
                <p class="kpi__value">{{ formatPercent(stats.kpis.utilization.value) }}</p>
                <div
                  class="meter"
                  role="meter"
                  aria-valuemin="0"
                  aria-valuemax="100"
                  :aria-valuenow="Math.round((stats.kpis.utilization.value ?? 0) * 100)"
                  :aria-label="$t('admin.statistics.kpi.utilization')"
                >
                  <span
                    class="meter__fill"
                    :style="{ transform: `scaleX(${stats.kpis.utilization.value ?? 0})` }"
                  />
                </div>
                <p class="kpi__hint">{{ $t('admin.statistics.kpi.utilization_hint') }}</p>
              </article>
            </div>

            <!-- ── Mitglieder ─────────────────────────────────────── -->
            <section class="block reveal" style="--i: 2" aria-labelledby="stats-members">
              <header class="block__head">
                <span class="block__index" aria-hidden="true">01</span>
                <h2 id="stats-members" class="block__title">
                  {{ $t('admin.statistics.members.title') }}
                </h2>
              </header>

              <div class="panel panel--chart">
                <h3 class="panel__title">{{ registrationsChartLabel }}</h3>
                <UiChart
                  class="chart-registrations"
                  type="area"
                  :series="registrationsSeries"
                  :label="registrationsChartLabel"
                  curve="linear"
                  :height="200"
                  :show-legend="false"
                  :y-min="0"
                  :y-max="registrationsAxisMax"
                />
              </div>

              <div class="pair">
                <div class="panel">
                  <h3 class="panel__title">{{ $t('admin.statistics.members.roles') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.members.roles_hint') }}</p>
                  <StackBar :segments="roleSegments" />
                </div>

                <div class="panel">
                  <h3 class="panel__title">{{ $t('admin.statistics.members.activity') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.members.activity_hint') }}</p>
                  <StackBar :segments="activitySegments" />
                  <div v-if="pendingCount || suspendedCount" class="status-links">
                    <NuxtLink
                      v-if="pendingCount"
                      to="/admin/users?status=PENDING"
                      class="status-link status-link--amber"
                    >
                      <span class="status-link__text">{{
                        $t('admin.statistics.members.pending', pendingCount)
                      }}</span>
                    </NuxtLink>
                    <NuxtLink
                      v-if="suspendedCount"
                      to="/admin/users?status=SUSPENDED"
                      class="status-link"
                    >
                      <span class="status-link__text">{{
                        $t('admin.statistics.members.suspended', { n: suspendedCount })
                      }}</span>
                    </NuxtLink>
                  </div>
                </div>
              </div>
              <div class="panel panel--wide newsletter">
                <div class="newsletter__head">
                  <h3 class="panel__title">{{ $t('admin.statistics.members.newsletter') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.members.newsletter_hint') }}</p>
                </div>
                <div class="newsletter__reach">
                  <p class="kpi__value">
                    {{ formatPercent(stats.members.newsletter.opt_in_rate) }}
                  </p>
                  <div
                    class="meter"
                    role="meter"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-valuenow="Math.round((stats.members.newsletter.opt_in_rate ?? 0) * 100)"
                    :aria-label="$t('admin.statistics.members.newsletter')"
                  >
                    <span
                      class="meter__fill"
                      :style="{ transform: `scaleX(${stats.members.newsletter.opt_in_rate ?? 0})` }"
                    />
                  </div>
                  <p class="panel__more">
                    {{ $t('admin.statistics.members.opted_in', stats.members.newsletter.opted_in) }}
                  </p>
                </div>
                <div class="newsletter__sent">
                  <p class="panel__more">{{ newsletterSentText }}</p>
                  <div class="status-links">
                    <NuxtLink to="/admin/newsletters" class="status-link">
                      <span class="status-link__text">{{
                        $t('admin.statistics.members.newsletters_link')
                      }}</span>
                    </NuxtLink>
                  </div>
                </div>
              </div>
            </section>

            <!-- ── Verleih ────────────────────────────────────────── -->
            <section class="block reveal" style="--i: 3" aria-labelledby="stats-loans">
              <header class="block__head">
                <span class="block__index" aria-hidden="true">02</span>
                <h2 id="stats-loans" class="block__title">
                  {{ $t('admin.statistics.loans.title') }}
                </h2>
              </header>

              <div class="panel panel--chart">
                <h3 class="panel__title">{{ loansChartLabel }}</h3>
                <UiChart
                  class="chart-loans"
                  type="column"
                  stacked
                  :series="loanSeries"
                  :label="loansChartLabel"
                  :height="220"
                  :y-min="0"
                  :y-max="loansAxisMax"
                />
              </div>

              <dl class="figures">
                <div class="figures__item">
                  <dt>{{ $t('admin.statistics.loans.avg_duration') }}</dt>
                  <dd>
                    {{ formatDecimal(stats.loans.avg_duration_days) }}
                    <small v-if="stats.loans.avg_duration_days !== null">{{
                      $t('admin.statistics.loans.days')
                    }}</small>
                  </dd>
                </div>
                <div class="figures__item">
                  <dt>{{ $t('admin.statistics.loans.extension_rate') }}</dt>
                  <dd>{{ formatPercent(stats.loans.extension_rate) }}</dd>
                </div>
                <div
                  class="figures__item"
                  :class="{ 'figures__item--warn': (stats.loans.overdue_rate ?? 0) >= 0.15 }"
                >
                  <dt>{{ $t('admin.statistics.loans.overdue_rate') }}</dt>
                  <dd>{{ formatPercent(stats.loans.overdue_rate) }}</dd>
                </div>
              </dl>
              <p class="figures__note">{{ $t('admin.statistics.loans.rates_hint') }}</p>

              <!-- Top vs. Ladenhüter: side by side on wide screens, a toggle on phones -->
              <div class="duel">
                <div class="duel__toggle" role="tablist">
                  <button
                    v-for="side in ['top', 'shelf'] as const"
                    :id="`duel-tab-${side}`"
                    :key="side"
                    type="button"
                    role="tab"
                    class="duel__tab"
                    :class="{ 'is-active': duelSide === side }"
                    :aria-selected="duelSide === side"
                    :aria-controls="`duel-${side}`"
                    @click="duelSide = side"
                  >
                    {{ $t(`admin.statistics.loans.${side}`) }}
                  </button>
                </div>

                <div
                  id="duel-top"
                  class="panel duel__side duel__side--top"
                  :class="{ 'is-shown': duelSide === 'top' }"
                  role="tabpanel"
                  aria-labelledby="duel-tab-top"
                >
                  <h3 class="panel__title">{{ $t('admin.statistics.loans.top') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.loans.top_hint') }}</p>
                  <ol v-if="stats.loans.top_games.length" class="rank">
                    <li
                      v-for="(game, i) in stats.loans.top_games"
                      :key="game.game_id"
                      class="rank__item"
                    >
                      <span class="rank__pos">{{ i + 1 }}</span>
                      <div class="rank__main">
                        <NuxtLink :to="`/games/${game.slug}`" class="rank__link"
                          ><span class="rank__title">{{ game.title }}</span></NuxtLink
                        >
                        <span class="rank__bar" aria-hidden="true">
                          <span
                            class="rank__bar-fill"
                            :style="{ transform: `scaleX(${game.count / topMax})` }"
                          />
                        </span>
                      </div>
                      <span class="rank__value">{{
                        $t('admin.statistics.loans.count', game.count)
                      }}</span>
                    </li>
                  </ol>
                  <p v-else class="panel__empty">{{ $t('admin.statistics.loans.empty') }}</p>
                </div>

                <div
                  id="duel-shelf"
                  class="panel duel__side duel__side--shelf"
                  :class="{ 'is-shown': duelSide === 'shelf' }"
                  role="tabpanel"
                  aria-labelledby="duel-tab-shelf"
                >
                  <h3 class="panel__title">{{ $t('admin.statistics.loans.shelf') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.loans.shelf_hint') }}</p>
                  <ol v-if="stats.loans.shelf_warmers.length" class="dust">
                    <li
                      v-for="game in stats.loans.shelf_warmers"
                      :key="game.game_id"
                      class="dust__item"
                    >
                      <span
                        class="dust__mark"
                        :class="{ 'dust__mark--never': !game.last_loan_at }"
                        aria-hidden="true"
                      />
                      <div class="dust__main">
                        <NuxtLink :to="`/games/${game.slug}`" class="dust__link"
                          ><span class="dust__title">{{ game.title }}</span></NuxtLink
                        >
                        <span class="dust__meta">{{ shelfMeta(game) }}</span>
                      </div>
                    </li>
                  </ol>
                  <p v-else class="panel__empty">{{ $t('admin.statistics.loans.empty') }}</p>
                </div>
              </div>

              <div class="pair">
                <div class="panel">
                  <h3 class="panel__title">{{ $t('admin.statistics.loans.reserved') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.loans.reserved_hint') }}</p>
                  <ul v-if="stats.loans.most_reserved.length" class="queue">
                    <li
                      v-for="game in stats.loans.most_reserved"
                      :key="game.game_id"
                      class="queue__item"
                    >
                      <NuxtLink :to="`/games/${game.slug}`" class="queue__link"
                        ><span class="queue__title">{{ game.title }}</span></NuxtLink
                      >
                      <span class="queue__dots" aria-hidden="true">
                        <span v-for="n in Math.min(game.waiting, 6)" :key="n" class="queue__dot" />
                      </span>
                      <span class="queue__value">{{
                        $t('admin.statistics.loans.waiting', game.waiting)
                      }}</span>
                    </li>
                  </ul>
                  <p v-else class="panel__empty">
                    {{ $t('admin.statistics.loans.reserved_empty') }}
                  </p>
                </div>

                <div class="panel">
                  <h3 class="panel__title">{{ $t('admin.statistics.loans.by_location') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.loans.by_location_hint') }}</p>
                  <UiChart
                    v-if="stats.loans.by_location.length"
                    class="chart-locations"
                    type="bar"
                    :series="locationSeries"
                    :label="$t('admin.statistics.loans.by_location')"
                    :height="Math.max(120, stats.loans.by_location.length * 44)"
                    :show-legend="false"
                    :show-grid="false"
                    :y-max="locationsAxisMax"
                  />
                  <p v-else class="panel__empty">{{ $t('admin.statistics.loans.empty') }}</p>
                </div>
              </div>
            </section>

            <!-- ── Bestand ────────────────────────────────────────── -->
            <section class="block reveal" style="--i: 4" aria-labelledby="stats-inventory">
              <header class="block__head">
                <span class="block__index" aria-hidden="true">03</span>
                <h2 id="stats-inventory" class="block__title">
                  {{ $t('admin.statistics.inventory.title') }}
                </h2>
              </header>

              <dl class="figures figures--ledger">
                <div class="figures__item">
                  <dt>{{ $t('admin.statistics.inventory.games') }}</dt>
                  <dd>{{ formatCount(stats.inventory.games.value) }}</dd>
                  <span class="figures__sub">{{ addedText(stats.inventory.games) }}</span>
                </div>
                <div class="figures__item">
                  <dt>{{ $t('admin.statistics.inventory.copies') }}</dt>
                  <dd>{{ formatCount(stats.inventory.copies.value) }}</dd>
                  <span class="figures__sub">{{ addedText(stats.inventory.copies) }}</span>
                </div>
                <div class="figures__item">
                  <dt>{{ $t('admin.statistics.inventory.damage_reports') }}</dt>
                  <dd>{{ formatCount(stats.inventory.damage_reports.value ?? 0) }}</dd>
                  <DeltaChip :kpi="stats.inventory.damage_reports" class="figures__delta" />
                </div>
              </dl>

              <div class="pair">
                <div class="panel">
                  <h3 class="panel__title">{{ $t('admin.statistics.inventory.conditions') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.inventory.conditions_hint') }}</p>
                  <StackBar :segments="conditionSegments" />
                  <div v-if="toReviewCount" class="status-links">
                    <NuxtLink to="/admin/copy-review" class="status-link status-link--amber">
                      <span class="status-link__text">{{
                        $t('admin.statistics.inventory.to_review', toReviewCount)
                      }}</span>
                    </NuxtLink>
                  </div>
                </div>

                <div class="panel">
                  <h3 class="panel__title">{{ $t('admin.statistics.inventory.returns') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.inventory.returns_hint') }}</p>
                  <StackBar v-if="returnSegments.length" :segments="returnSegments" />
                  <p v-else class="panel__empty">
                    {{ $t('admin.statistics.inventory.returns_empty') }}
                  </p>
                  <div class="status-links">
                    <NuxtLink to="/admin/damage-reports" class="status-link">
                      <span class="status-link__text">{{
                        $t('admin.statistics.inventory.reports_link')
                      }}</span>
                    </NuxtLink>
                  </div>
                </div>
              </div>

              <div class="pair">
                <div class="panel">
                  <h3 class="panel__title">
                    {{ $t('admin.statistics.inventory.unavailable') }}
                    <span v-if="stats.inventory.unavailable_games.total" class="panel__count">{{
                      stats.inventory.unavailable_games.total
                    }}</span>
                  </h3>
                  <p class="panel__hint">
                    {{ $t('admin.statistics.inventory.unavailable_hint') }}
                  </p>
                  <ul v-if="stats.inventory.unavailable_games.games.length" class="blocked">
                    <li
                      v-for="game in stats.inventory.unavailable_games.games"
                      :key="game.game_id"
                      class="blocked__item"
                    >
                      <NuxtLink :to="`/games/${game.slug}`" class="blocked__link"
                        ><span class="blocked__title">{{ game.title }}</span></NuxtLink
                      >
                      <span class="reason" :class="`reason--${game.reason.toLowerCase()}`">{{
                        $t(`admin.statistics.inventory.reasons.${game.reason}`)
                      }}</span>
                    </li>
                  </ul>
                  <p v-else class="panel__empty">
                    {{ $t('admin.statistics.inventory.unavailable_empty') }}
                  </p>
                  <p v-if="unavailableMore" class="panel__more">
                    {{ $t('admin.statistics.inventory.unavailable_more', unavailableMore) }}
                  </p>
                </div>

                <div class="panel">
                  <h3 class="panel__title">{{ $t('admin.statistics.inventory.most_damaged') }}</h3>
                  <p class="panel__hint">
                    {{ $t('admin.statistics.inventory.most_damaged_hint') }}
                  </p>
                  <ol v-if="stats.inventory.most_damaged.length" class="rank rank--damage">
                    <li
                      v-for="(game, i) in stats.inventory.most_damaged"
                      :key="game.game_id"
                      class="rank__item"
                    >
                      <span class="rank__pos">{{ i + 1 }}</span>
                      <div class="rank__main">
                        <NuxtLink :to="`/games/${game.slug}`" class="rank__link"
                          ><span class="rank__title">{{ game.title }}</span></NuxtLink
                        >
                        <span class="rank__bar" aria-hidden="true">
                          <span
                            class="rank__bar-fill"
                            :style="{ transform: `scaleX(${game.count / damageMax})` }"
                          />
                        </span>
                      </div>
                      <span class="rank__value">{{
                        $t('admin.statistics.inventory.reports_count', game.count)
                      }}</span>
                    </li>
                  </ol>
                  <p v-else class="panel__empty">
                    {{ $t('admin.statistics.inventory.most_damaged_empty') }}
                  </p>
                </div>
              </div>
            </section>

            <!-- ── Finanzen ───────────────────────────────────────── -->
            <section class="block reveal" style="--i: 5" aria-labelledby="stats-finance">
              <header class="block__head">
                <span class="block__index" aria-hidden="true">04</span>
                <h2 id="stats-finance" class="block__title">
                  {{ $t('admin.statistics.finance.title') }}
                </h2>
              </header>

              <dl class="figures figures--ledger">
                <div class="figures__item figures__item--net">
                  <dt>{{ $t('admin.statistics.finance.net') }}</dt>
                  <dd>{{ formatMoney(stats.finance.net_cents) }}</dd>
                  <DeltaChip :kpi="netKpi" money class="figures__delta" />
                </div>
                <div class="figures__item">
                  <dt>{{ $t('admin.statistics.finance.memberships') }}</dt>
                  <dd>{{ formatMoney(stats.finance.memberships.gross_cents) }}</dd>
                  <span v-if="stats.finance.memberships.refunded_cents" class="figures__sub">{{
                    $t('admin.statistics.finance.refunded', {
                      amount: formatMoney(stats.finance.memberships.refunded_cents),
                    })
                  }}</span>
                </div>
                <div class="figures__item">
                  <dt>{{ $t('admin.statistics.finance.tokens') }}</dt>
                  <dd>{{ formatMoney(stats.finance.tokens.gross_cents) }}</dd>
                  <span class="figures__sub">{{
                    $t(
                      'admin.statistics.finance.token_packs',
                      {
                        n: formatCount(stats.finance.tokens.count),
                        tokens: formatCount(stats.finance.tokens.tokens),
                      },
                      stats.finance.tokens.count
                    )
                  }}</span>
                </div>
              </dl>

              <div class="panel panel--chart">
                <h3 class="panel__title">{{ financeChartLabel }}</h3>
                <UiChart
                  class="chart-finance"
                  type="column"
                  stacked
                  :series="financeSeries"
                  :label="financeChartLabel"
                  :height="220"
                  :y-min="0"
                  :y-max="financeAxisMax"
                />
              </div>

              <div class="pair">
                <div class="panel">
                  <h3 class="panel__title">{{ $t('admin.statistics.finance.by_type') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.finance.by_type_hint') }}</p>
                  <ul class="bill">
                    <li v-for="row in membershipRows" :key="row.type" class="bill__row">
                      <span class="bill__label">{{ row.label }}</span>
                      <span class="bill__count">{{
                        $t('admin.statistics.finance.type_count', { n: formatCount(row.count) })
                      }}</span>
                      <span class="bill__amount">{{ formatMoney(row.cents) }}</span>
                    </li>
                  </ul>
                </div>

                <div class="panel">
                  <h3 class="panel__title">{{ $t('admin.statistics.finance.statement') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.finance.statement_hint') }}</p>
                  <ul class="bill bill--statement">
                    <li class="bill__row">
                      <span class="bill__label">{{
                        $t('admin.statistics.finance.statement_income')
                      }}</span>
                      <span class="bill__amount">{{ formatMoney(statement.income) }}</span>
                    </li>
                    <li class="bill__row bill__row--minus">
                      <span class="bill__label">{{
                        $t('admin.statistics.finance.statement_refunds')
                      }}</span>
                      <span class="bill__amount">{{ deduction(statement.refunds) }}</span>
                    </li>
                    <li class="bill__row bill__row--minus">
                      <span class="bill__label">{{
                        $t('admin.statistics.finance.statement_payouts')
                      }}</span>
                      <span class="bill__amount">{{ deduction(statement.payouts) }}</span>
                    </li>
                    <li class="bill__row bill__row--total">
                      <span class="bill__label">{{ $t('admin.statistics.finance.net') }}</span>
                      <span class="bill__amount">{{ formatMoney(stats.finance.net_cents) }}</span>
                    </li>
                  </ul>
                  <div v-if="openDuplicates.count || openCancellations.count" class="status-links">
                    <NuxtLink
                      v-if="openDuplicates.count"
                      to="/admin/cancellations"
                      class="status-link status-link--amber"
                    >
                      <span class="status-link__text">{{
                        $t(
                          'admin.statistics.finance.open_duplicates',
                          { n: openDuplicates.count, amount: formatMoney(openDuplicates.cents) },
                          openDuplicates.count
                        )
                      }}</span>
                    </NuxtLink>
                    <NuxtLink
                      v-if="openCancellations.count"
                      to="/admin/cancellations"
                      class="status-link status-link--amber"
                    >
                      <span class="status-link__text">{{
                        $t(
                          'admin.statistics.finance.open_cancellations',
                          {
                            n: openCancellations.count,
                            amount: formatMoney(openCancellations.cents),
                          },
                          openCancellations.count
                        )
                      }}</span>
                    </NuxtLink>
                  </div>
                </div>
              </div>
              <p class="figures__note">{{ $t('admin.statistics.finance.note') }}</p>
            </section>

            <!-- ── Tokens ─────────────────────────────────────────── -->
            <section class="block reveal" style="--i: 6" aria-labelledby="stats-tokens">
              <header class="block__head">
                <span class="block__index" aria-hidden="true">05</span>
                <h2 id="stats-tokens" class="block__title">
                  {{ $t('admin.statistics.tokens.title') }}
                </h2>
              </header>

              <div class="pair">
                <div class="panel">
                  <h3 class="panel__title">{{ $t('admin.statistics.tokens.flow') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.tokens.flow_hint') }}</p>
                  <ul class="bill bill--tokens">
                    <li
                      v-for="row in tokenFlowRows"
                      :key="row.key"
                      class="bill__row"
                      :class="{ 'bill__row--minus': row.sign < 0 }"
                    >
                      <span class="bill__label">{{ row.label }}</span>
                      <span class="bill__amount">{{
                        row.value ? formatDiff(row.sign * row.value) : '0'
                      }}</span>
                    </li>
                  </ul>
                </div>

                <div class="panel">
                  <h3 class="panel__title">{{ $t('admin.statistics.tokens.spent_by_type') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.tokens.spent_by_type_hint') }}</p>
                  <StackBar v-if="spendSegments.length" :segments="spendSegments" />
                  <p v-else class="panel__empty">{{ $t('admin.statistics.tokens.spent_empty') }}</p>
                </div>
              </div>

              <div class="panel panel--wide circulating">
                <div>
                  <h3 class="panel__title">{{ $t('admin.statistics.tokens.circulating') }}</h3>
                  <p class="panel__hint">{{ $t('admin.statistics.tokens.circulating_hint') }}</p>
                </div>
                <div class="circulating__figure">
                  <p class="kpi__value">{{ formatCount(stats.token_flow.circulating.normal) }}</p>
                  <p class="panel__more">
                    {{ $t('admin.statistics.tokens.circulating_normal') }}
                    <template v-if="stats.token_flow.circulating.legacy">
                      ·
                      {{
                        $t('admin.statistics.tokens.circulating_legacy', {
                          n: formatCount(stats.token_flow.circulating.legacy),
                        })
                      }}
                    </template>
                  </p>
                  <p class="circulating__value">
                    {{
                      $t('admin.statistics.tokens.circulating_value', {
                        amount: formatMoney(stats.token_flow.circulating.normal_value_cents),
                      })
                    }}
                  </p>
                </div>
                <div class="circulating__figure">
                  <p class="kpi__value circulating__bonus">
                    {{ formatCount(stats.token_flow.circulating.bonus) }}
                  </p>
                  <p class="panel__more">{{ $t('admin.statistics.tokens.circulating_bonus') }}</p>
                </div>
              </div>
            </section>

            <p class="stats-footnote">
              {{ $t('admin.statistics.generated', { time: generatedTime }) }}
            </p>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, h, type FunctionalComponent } from 'vue'
import type { AdminStatistics, StatisticsKpi, StatisticsRange } from '~/composables/useAdmin'

definePageMeta({ middleware: ['auth', 'admin'] })

const RANGES: StatisticsRange[] = ['30d', '90d', '365d', 'all']
const NEW_GAME_DAYS = 60

const { fetchStatistics } = useAdmin()
const { t } = useI18n()
const { notify } = useDialogs()
const route = useRoute()
const router = useRouter()

const initialRange = RANGES.find((r) => r === route.query.range) ?? '90d'
const range = ref<StatisticsRange>(initialRange)
const stats = ref<AdminStatistics | null>(null)
const loading = ref(true)
const duelSide = ref<'top' | 'shelf'>('top')
const rangeIndex = computed(() => RANGES.indexOf(range.value))

// Only the newest request may write its result; a slower, older one is dropped.
let requestId = 0

async function load(next: StatisticsRange) {
  const id = ++requestId
  loading.value = true
  try {
    const result = await fetchStatistics(next)
    if (id !== requestId) return
    stats.value = result
  } catch (err: unknown) {
    if (id !== requestId) return
    notify((err as { message?: string }).message ?? t('admin.errors.load'), 'error')
    // Keep showing what matches the data on screen.
    if (stats.value) range.value = stats.value.range
  } finally {
    if (id === requestId) loading.value = false
  }
}

function selectRange(next: StatisticsRange) {
  if (next === range.value) return
  range.value = next
  router.replace({ query: { ...route.query, range: next } })
  load(next)
}

function onRangeKey(event: KeyboardEvent) {
  const step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[event.key]
  if (!step) return
  event.preventDefault()
  const next = RANGES[(rangeIndex.value + step + RANGES.length) % RANGES.length]!
  selectRange(next)
  const group = event.currentTarget as HTMLElement
  requestAnimationFrame(() => group.querySelector<HTMLElement>('[aria-checked="true"]')?.focus())
}

onMounted(() => load(range.value))

// ── Derived ────────────────────────────────────────────────────────

const compareText = computed(() => {
  const s = stats.value
  if (!s) return ''
  return s.previous_from && s.previous_to
    ? t('admin.statistics.compared_with', { period: formatPeriod(s.previous_from, s.previous_to) })
    : t('admin.statistics.since_start')
})

const bucketWord = computed(() => t(`admin.statistics.buckets.${stats.value?.bucket ?? 'week'}`))
const registrationsChartLabel = computed(() =>
  t('admin.statistics.members.registrations_chart', { bucket: bucketWord.value })
)
const loansChartLabel = computed(() =>
  t('admin.statistics.loans.chart', { bucket: bucketWord.value })
)

const spark = computed(() => {
  const s = stats.value
  if (!s) return { line: '', area: '' }
  const values = sumSeries(s.loans.series.single, s.loans.series.package)
  // Without any loans a flat line at the bottom would read as a progress bar.
  if (!values.some((v) => v > 0)) return { line: '', area: '' }
  return sparklinePaths(values, 300, 90)
})

// A series of zeros is no data: basix then shows its empty state instead of
// a flat line on an axis labelled "0" six times.
const registrationValues = computed(
  () => stats.value?.members.registrations_series.map((p) => p.value) ?? []
)
const registrationsAxisMax = computed(() => countAxisMax(Math.max(0, ...registrationValues.value)))

const registrationsSeries = computed(() => {
  const s = stats.value
  if (!s) return []
  return [
    {
      name: t('admin.statistics.kpi.registrations'),
      data: registrationsAxisMax.value ? chartPoints(s.members.registrations_series, s.bucket) : [],
    },
  ]
})

// Stacked columns: the axis has to fit both series on top of each other.
const loansAxisMax = computed(() => {
  const s = stats.value
  if (!s) return undefined
  return countAxisMax(Math.max(0, ...sumSeries(s.loans.series.single, s.loans.series.package)))
})

const loanSeries = computed(() => {
  const s = stats.value
  if (!s) return []
  const any = loansAxisMax.value !== undefined
  return [
    {
      name: t('admin.statistics.loans.single'),
      data: any ? chartPoints(s.loans.series.single, s.bucket) : [],
    },
    {
      name: t('admin.statistics.loans.package'),
      data: any ? chartPoints(s.loans.series.package, s.bucket) : [],
    },
  ]
})

const locationsAxisMax = computed(() =>
  countAxisMax(Math.max(0, ...(stats.value?.loans.by_location.map((l) => l.count) ?? [])))
)

const locationSeries = computed(() => [
  {
    name: t('admin.statistics.kpi.loans'),
    data: (stats.value?.loans.by_location ?? []).map((l) => ({
      label: l.location ?? t('admin.statistics.loans.no_location'),
      value: l.count,
    })),
  },
])

const roleSegments = computed(() => {
  const roles = stats.value?.members.by_role
  if (!roles) return []
  return [
    { key: 'member', label: t('admin.users.role_label_member'), value: roles.MEMBER },
    { key: 'supporter', label: t('admin.users.role_label_supporter'), value: roles.SUPPORTER },
    { key: 'user', label: t('admin.users.role_label_user'), value: roles.USER },
  ]
})

const activitySegments = computed(() => {
  const a = stats.value?.members.activity
  if (!a) return []
  return [
    { key: 'recent', label: t('admin.statistics.members.activity_30'), value: a.last_30d },
    {
      key: 'mid',
      label: t('admin.statistics.members.activity_90'),
      value: a.last_90d - a.last_30d,
    },
    { key: 'idle', label: t('admin.statistics.members.activity_inactive'), value: a.inactive },
  ]
})

// ── Bestand ──

const CONDITIONS = [
  ['NEW', 'cond-new', 'common.badge.condition_new'],
  ['VERY_GOOD', 'cond-very-good', 'common.badge.condition_very_good'],
  ['GOOD', 'cond-good', 'common.badge.condition_good'],
  ['REVIEW', 'cond-review', 'common.badge.condition_review'],
  ['DAMAGED', 'cond-damaged', 'common.badge.condition_damaged'],
  ['LOCKED', 'cond-locked', 'common.badge.condition_locked'],
] as const

// Empty conditions stay out of the legend; six rows of mostly zeros say little.
const conditionSegments = computed(() => {
  const counts = stats.value?.inventory.by_condition
  if (!counts) return []
  return CONDITIONS.map(([key, cls, label]) => ({
    key: cls,
    label: t(label),
    value: counts[key],
  })).filter((s) => s.value > 0)
})

const returnSegments = computed(() => {
  const r = stats.value?.inventory.return_conditions
  if (!r) return []
  return [
    { key: 'ret-good', label: t('common.badge.good'), value: r.GOOD },
    { key: 'ret-worn', label: t('common.badge.worn'), value: r.WORN },
    { key: 'ret-damaged', label: t('common.badge.damaged'), value: r.DAMAGED },
    { key: 'ret-unknown', label: t('admin.statistics.inventory.return_unknown'), value: r.UNKNOWN },
  ].filter((s) => s.value > 0)
})

const toReviewCount = computed(() => stats.value?.inventory.by_condition.REVIEW ?? 0)
const unavailableMore = computed(() => {
  const u = stats.value?.inventory.unavailable_games
  return u ? u.total - u.games.length : 0
})
const damageMax = computed(() =>
  Math.max(1, ...(stats.value?.inventory.most_damaged.map((g) => g.count) ?? []))
)

/** "+3 neu · vorher 1"; just "+3 neu" for the whole time. */
function addedText(figure: { added: number; added_previous: number | null }): string {
  const added = t('admin.statistics.inventory.added', { n: formatCount(figure.added) })
  if (figure.added_previous === null) return added
  return `${added} · ${t('admin.statistics.inventory.added_previous', {
    n: formatCount(figure.added_previous),
  })}`
}

const newsletterSentText = computed(() => {
  const n = stats.value?.members.newsletter
  if (!n || n.sent === 0) return t('admin.statistics.members.sent_none')
  return t(
    'admin.statistics.members.sent',
    { sent: formatCount(n.sent), recipients: formatCount(n.recipients) },
    n.sent
  )
})

// ── Finanzen & Tokens ──

const netKpi = computed(() => ({
  value: stats.value?.finance.net_cents ?? 0,
  previous: stats.value?.finance.previous_net_cents ?? null,
}))

const financeChartLabel = computed(() =>
  t('admin.statistics.finance.chart', { bucket: bucketWord.value })
)

// The chart shows euros; the API speaks cents.
const financeAxisMax = computed(() => {
  const s = stats.value?.finance.series
  if (!s) return undefined
  return countAxisMax(Math.max(0, ...sumSeries(s.memberships, s.tokens).map((c) => c / 100)))
})

const financeSeries = computed(() => {
  const s = stats.value
  if (!s) return []
  const any = financeAxisMax.value !== undefined
  const euros = (points: typeof s.finance.series.tokens) =>
    any ? chartPoints(points, s.bucket).map((p) => ({ ...p, value: p.value / 100 })) : []
  return [
    { name: t('admin.statistics.finance.memberships'), data: euros(s.finance.series.memberships) },
    { name: t('admin.statistics.finance.tokens'), data: euros(s.finance.series.tokens) },
  ]
})

const membershipRows = computed(() => {
  const byType = stats.value?.finance.memberships.by_type
  if (!byType) return []
  return (['MEMBER', 'SUPPORTER', 'RENEWAL'] as const).map((type) => ({
    type,
    label: t(`admin.statistics.finance.types.${type}`),
    ...byType[type],
  }))
})

/** Eingänge − Erstattungen − Auszahlungen = netto (matches net_cents). */
const statement = computed(() => {
  const f = stats.value?.finance
  if (!f) return { income: 0, refunds: 0, payouts: 0 }
  return {
    income: f.memberships.gross_cents + f.tokens.gross_cents,
    refunds: f.memberships.refunded_cents + f.tokens.refunded_cents,
    payouts: f.cancellation_payouts_cents,
  }
})

/** "−€ 29" for a deduction in the statement; nothing deducted is just "€ 0". */
function deduction(cents: number): string {
  return cents ? formatMoneyDiff(-cents) : formatMoney(0)
}

const openDuplicates = computed(
  () => stats.value?.finance.open.duplicates ?? { count: 0, cents: 0 }
)
const openCancellations = computed(
  () => stats.value?.finance.open.cancellations ?? { count: 0, cents: 0 }
)

const tokenFlowRows = computed(() => {
  const f = stats.value?.token_flow
  if (!f) return []
  return [
    { key: 'purchased', sign: 1, value: f.purchased },
    { key: 'bonus_granted', sign: 1, value: f.bonus_granted },
    { key: 'spent', sign: -1, value: f.spent },
    { key: 'expired', sign: -1, value: f.expired },
    { key: 'returned', sign: -1, value: f.returned },
  ].map((row) => ({ ...row, label: t(`admin.statistics.tokens.${row.key}`) }))
})

const SPEND_TYPES = ['BORROW', 'EXTENSION', 'RESERVATION', 'LATE_FEE', 'DEPOSIT_FORFEIT'] as const

const spendSegments = computed(() => {
  const byType = stats.value?.token_flow.spent_by_type
  if (!byType) return []
  return SPEND_TYPES.map((type) => ({
    key: `spend-${type.toLowerCase().replace('_', '-')}`,
    label: t(`admin.statistics.tokens.types.${type}`),
    value: byType[type],
  })).filter((s) => s.value > 0)
})

const pendingCount = computed(() => stats.value?.members.status.PENDING ?? 0)
const suspendedCount = computed(() => stats.value?.members.status.SUSPENDED ?? 0)
const topMax = computed(() =>
  Math.max(1, ...(stats.value?.loans.top_games.map((g) => g.count) ?? []))
)

const generatedTime = computed(() =>
  stats.value
    ? new Date(stats.value.generated_at).toLocaleTimeString('de-AT', {
        hour: '2-digit',
        minute: '2-digit',
      })
    : ''
)

/**
 * "zuletzt vor 3 Monaten" or "noch nie verliehen"; recently added games
 * are no real shelf warmers yet, so the line says when they arrived.
 */
function shelfMeta(game: AdminStatistics['loans']['shelf_warmers'][number]): string {
  const parts = [
    game.last_loan_at
      ? t('admin.statistics.loans.last', { since: formatSince(game.last_loan_at) })
      : t('admin.statistics.loans.never'),
  ]
  if (game.added_at && daysAgo(game.added_at) < NEW_GAME_DAYS) {
    parts.push(t('admin.statistics.loans.new_game', { since: formatSince(game.added_at) }))
  }
  return parts.join(' · ')
}

// ── Small presentational pieces ───────────────────────────────────

/**
 * "+7 · vorher 35", tinted by direction. Without a previous period (range
 * "all") there is nothing to compare, so nothing is shown.
 */
const DeltaChip: FunctionalComponent<{ kpi: StatisticsKpi; money?: boolean }> = ({
  kpi,
  money,
}) => {
  const delta = kpiDelta(kpi)
  if (!delta) return null
  return h('p', { class: ['delta', `delta--${delta.direction}`] }, [
    h(
      'span',
      { class: 'delta__diff' },
      money ? formatMoneyDiff(delta.diff) : formatDiff(delta.diff)
    ),
    h(
      'span',
      { class: 'delta__prev' },
      t('admin.statistics.kpi.previous', {
        n: money ? formatMoney(kpi.previous ?? 0) : formatCount(kpi.previous ?? 0),
      })
    ),
  ])
}
// Typed, so a bare `money` attribute becomes true (an array would pass "").
DeltaChip.props = { kpi: { type: Object, required: true }, money: Boolean }

interface Segment {
  key: string
  label: string
  value: number
}

/** One bar split into proportional segments, with a legend underneath. */
const StackBar: FunctionalComponent<{ segments: Segment[] }> = ({ segments }) => {
  const widths = shares(segments.map((s) => s.value))
  return h('div', { class: 'stack' }, [
    h(
      'div',
      { class: 'stack__bar', 'aria-hidden': 'true' },
      segments.map((s, i) =>
        h('span', {
          key: s.key,
          class: ['stack__seg', `stack__seg--${s.key}`],
          style: { flexBasis: `${widths[i]}%` },
        })
      )
    ),
    h(
      'ul',
      { class: 'stack__legend' },
      segments.map((s) =>
        h('li', { key: s.key, class: 'stack__entry' }, [
          h('span', { class: ['stack__swatch', `stack__seg--${s.key}`], 'aria-hidden': 'true' }),
          h('span', { class: 'stack__label' }, s.label),
          h('strong', { class: 'stack__value' }, formatCount(s.value)),
        ])
      )
    ),
  ])
}
StackBar.props = ['segments']
</script>

<style lang="scss" scoped>
$nav-height: 64px;
$hero-muted: color-mix(in srgb, var(--secondary-text) 80%, transparent);
$accent: var(--accent-color);
$accent-soft: color-mix(in srgb, var(--accent-color) 14%, transparent);
$radius: 18px;
$ease-out: cubic-bezier(0.22, 1, 0.36, 1);

.admin-page {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  background: var(--background);
}

// ─── Hero (shared admin look) ──────────────────────────────────────
.page-hero {
  position: relative;
  background: var(--background);
  padding: calc(#{$nav-height} + 1.5rem) 1.25rem 1.25rem;
  overflow: hidden;

  &__backdrop {
    position: absolute;
    inset: 0;
    pointer-events: none;
  }

  &__glow {
    position: absolute;
    width: 420px;
    height: 420px;
    top: -140px;
    right: -80px;
    border-radius: 50%;
    filter: blur(90px);
    background: color-mix(in srgb, var(--accent-color) 18%, transparent);
  }

  &__dots {
    position: absolute;
    inset: 0;
    background-image: radial-gradient(
      circle,
      color-mix(in srgb, var(--primary-text) 6%, transparent) 1px,
      transparent 1px
    );
    background-size: 22px 22px;
    mask-image: radial-gradient(ellipse 80% 100% at 70% 50%, black 20%, transparent 100%);
  }

  &__body {
    position: relative;
    z-index: 1;
    max-width: 600px;
    margin: 0 auto;

    @media (min-width: $bp-lg) {
      max-width: 1040px;
    }
  }

  &__title {
    font-size: clamp(1.75rem, 6vw, 2.6rem);
    font-weight: 800;
    letter-spacing: -0.045em;
    color: var(--primary-text);
    margin: 0 0 0.5rem;
  }

  &__period {
    display: flex;
    flex-wrap: wrap;
    gap: 0.15rem 0.6rem;
    margin: 0;
    font-size: 0.8rem;
  }

  &__range {
    color: var(--primary-text);
    font-weight: 600;
  }

  &__compare {
    color: $hero-muted;
  }
}

// ─── Range switch ──────────────────────────────────────────────────
.range-bar {
  position: sticky;
  top: $nav-height;
  z-index: 20;
  padding: 0.6rem 1.25rem;
  background: color-mix(in srgb, var(--background) 88%, transparent);
  backdrop-filter: blur(12px);
  border-bottom: 1px solid color-mix(in srgb, var(--divider) 60%, transparent);
}

.range-switch {
  --count: 4;
  position: relative;
  display: grid;
  grid-template-columns: repeat(var(--count), 1fr);
  max-width: 600px;
  margin: 0 auto;
  padding: 4px;
  border-radius: 999px;
  background: var(--secondary-background);
  border: 1px solid var(--divider);

  @media (min-width: $bp-lg) {
    max-width: 1040px;

    // On wide screens the switch hugs the right edge instead of spanning.
    width: 100%;
    grid-template-columns: repeat(var(--count), 6.5rem);
    justify-content: end;
    background: none;
    border-color: transparent;
  }

  &__thumb {
    position: absolute;
    top: 4px;
    bottom: 4px;
    left: 4px;
    width: calc((100% - 8px) / var(--count));
    border-radius: 999px;
    background: $accent;
    box-shadow: 0 4px 14px color-mix(in srgb, var(--accent-color) 35%, transparent);
    transform: translateX(calc(var(--active) * 100%));
    transition: transform 0.38s $ease-out;

    @media (min-width: $bp-lg) {
      left: auto;
      right: 4px;
      width: 6.5rem;
      transform: translateX(calc((var(--active) - var(--count) + 1) * 100%));
    }
  }

  &__option {
    position: relative;
    z-index: 1;
    padding: 0.5rem 0.25rem;
    border: 0;
    border-radius: 999px;
    background: none;
    color: var(--secondary-text);
    font: inherit;
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;
    transition: color 0.25s;

    &:hover {
      color: var(--primary-text);
    }

    &.is-active {
      color: var(--accent-color-text);
    }

    &:focus-visible {
      outline: 2px solid $accent;
      outline-offset: 2px;
    }
  }
}

// ─── Content frame ─────────────────────────────────────────────────
.admin-content {
  flex: 1;
  padding: 1.25rem 1.25rem 4rem;

  &__inner {
    max-width: 600px;
    margin: 0 auto;

    @media (min-width: $bp-lg) {
      max-width: 1040px;
    }
  }
}

.stats-body {
  display: grid;
  gap: 1rem;
  transition: opacity 0.25s ease;

  &.is-refreshing {
    opacity: 0.5;
    pointer-events: none;
  }

  @media (min-width: $bp-lg) {
    grid-template-columns: 1.35fr 1fr;
    gap: 1.25rem;
    align-items: stretch;
  }
}

// Staggered rise on first render only; later range switches keep the DOM.
@keyframes rise {
  from {
    opacity: 0;
    transform: translateY(18px);
  }
  to {
    opacity: 1;
    transform: none;
  }
}

.reveal {
  animation: rise 0.6s $ease-out both;
  animation-delay: calc(var(--i, 0) * 90ms);
}

// ─── Lead KPI ──────────────────────────────────────────────────────
.lead {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  min-height: 210px;
  padding: 1.4rem 1.4rem 1.2rem;
  border-radius: $radius;
  background:
    radial-gradient(
      120% 90% at 0% 0%,
      color-mix(in srgb, var(--accent-color) 12%, transparent),
      transparent 60%
    ),
    var(--secondary-background);
  border: 1px solid color-mix(in srgb, var(--accent-color) 22%, var(--divider));

  &__spark {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    width: 100%;
    height: 58%;
    z-index: -1;
    // Uncovered left to right. (Drawing the stroke via pathLength and a
    // dash offset broke off halfway: Chrome measures the dash in screen
    // space under vector-effect: non-scaling-stroke.)
    animation: spark-reveal 1.3s $ease-out 0.15s both;
  }

  &__spark-area {
    fill: url(#lead-spark-fill);
  }

  &__spark-line {
    fill: none;
    stroke: $accent;
    stroke-width: 2;
    stroke-linejoin: round;
    stroke-linecap: round;
    vector-effect: non-scaling-stroke;
  }

  &__label {
    margin: 0;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: $accent;
  }

  &__figure {
    display: flex;
    align-items: baseline;
    flex-wrap: wrap;
    gap: 0.4rem 0.9rem;
    margin: 0.35rem 0 0.25rem;
  }

  &__value {
    display: inline-block;
    font-size: clamp(3.4rem, 15vw, 5rem);
    font-weight: 800;
    line-height: 0.95;
    letter-spacing: -0.06em;
    color: var(--primary-text);
    font-variant-numeric: tabular-nums;
  }

  &__hint {
    margin: 0;
    font-size: 0.75rem;
    color: var(--secondary-text);
  }

  @media (min-width: $bp-lg) {
    grid-row: span 1;
    min-height: 100%;

    // The card grows with the KPI column; keep the curve clear of the text.
    .lead__spark {
      height: 48%;
    }
  }
}

@keyframes spark-reveal {
  from {
    clip-path: inset(0 100% 0 0);
  }
  to {
    clip-path: inset(0 0 0 0);
  }
}

// ─── Delta chip (rendered by DeltaChip) ────────────────────────────
:deep(.delta) {
  display: inline-flex;
  align-items: baseline;
  gap: 0.4rem;
  margin: 0;
  font-size: 0.75rem;
  color: var(--secondary-text);
}

:deep(.delta__diff) {
  padding: 0.12rem 0.5rem;
  border-radius: 999px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  background: color-mix(in srgb, var(--secondary-text) 12%, transparent);
  color: var(--primary-text);
}

:deep(.delta--up .delta__diff) {
  background: var(--success-muted);
  color: var(--success-text);
}

:deep(.delta--down .delta__diff) {
  background: var(--error-muted);
  color: var(--error-text);
}

// ─── Secondary KPIs ────────────────────────────────────────────────
.kpis {
  display: grid;
  grid-auto-flow: column;
  grid-auto-columns: minmax(11rem, 1fr);
  gap: 0.75rem;
  overflow-x: auto;
  scroll-snap-type: x mandatory;
  // Snap to the padded edge, or the first card gets scrolled flush left.
  scroll-padding-inline: 1.25rem;
  // Let the strip bleed to the screen edge on phones.
  margin: 0 -1.25rem;
  padding: 0 1.25rem 0.25rem;
  scrollbar-width: none;

  &::-webkit-scrollbar {
    display: none;
  }

  @media (min-width: $bp-sm) {
    margin: 0;
    padding: 0;
    overflow: visible;
  }

  @media (min-width: $bp-lg) {
    grid-auto-flow: row;
    grid-auto-columns: auto;
  }
}

.kpi {
  scroll-snap-align: start;
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
  padding: 1rem 1.1rem;
  border-radius: 14px;
  background: var(--secondary-background);
  border: 1px solid var(--divider);

  @media (min-width: $bp-lg) {
    display: grid;
    grid-template-columns: 1fr auto;
    align-items: baseline;
    column-gap: 1rem;

    .kpi__label,
    .kpi__hint,
    .meter {
      grid-column: 1 / -1;
    }
  }

  &__label {
    margin: 0;
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--secondary-text);
  }

  &__value {
    margin: 0;
    font-size: 1.9rem;
    font-weight: 800;
    letter-spacing: -0.05em;
    line-height: 1;
    color: var(--primary-text);
    font-variant-numeric: tabular-nums;
  }

  &__hint {
    margin: 0;
    font-size: 0.7rem;
    color: var(--secondary-text);
  }
}

.meter {
  height: 6px;
  border-radius: 999px;
  overflow: hidden;
  background: color-mix(in srgb, var(--secondary-text) 15%, transparent);

  &__fill {
    display: block;
    height: 100%;
    background: linear-gradient(
      90deg,
      color-mix(in srgb, var(--accent-color) 60%, transparent),
      $accent
    );
    transform-origin: left center;
    transition: transform 0.8s $ease-out;
  }
}

// ─── Number tick on range switch ───────────────────────────────────
.tick-enter-active,
.tick-leave-active {
  transition:
    opacity 0.18s ease,
    transform 0.18s ease;
}

.tick-enter-from {
  opacity: 0;
  transform: translateY(0.25em);
}

.tick-leave-to {
  opacity: 0;
  transform: translateY(-0.25em);
}

// ─── Blocks ────────────────────────────────────────────────────────
.block {
  display: grid;
  gap: 0.75rem;
  margin-top: 1.25rem;

  @media (min-width: $bp-lg) {
    grid-column: 1 / -1;
    grid-template-columns: repeat(2, 1fr);
    gap: 1.25rem;
    margin-top: 2rem;

    > .block__head,
    > .panel--chart,
    > .figures,
    > .figures__note,
    > .duel {
      grid-column: 1 / -1;
    }

    > .pair {
      display: contents;
    }
  }

  &__head {
    display: flex;
    align-items: baseline;
    gap: 0.75rem;
    padding-bottom: 0.4rem;
    border-bottom: 1px solid var(--divider);
  }

  &__index {
    font-size: 0.72rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    color: $accent;
    letter-spacing: 0.08em;
  }

  &__title {
    margin: 0;
    font-size: 1.35rem;
    font-weight: 800;
    letter-spacing: -0.03em;
    color: var(--primary-text);
  }
}

.pair {
  display: grid;
  gap: 0.75rem;

  @media (min-width: $bp-sm) {
    grid-template-columns: repeat(2, 1fr);
  }
}

.panel {
  min-width: 0;
  padding: 1.1rem 1.1rem 1rem;
  border-radius: $radius;
  background: var(--secondary-background);
  border: 1px solid var(--divider);

  &__title {
    margin: 0;
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--primary-text);
  }

  &__hint {
    margin: 0.15rem 0 0.9rem;
    font-size: 0.72rem;
    color: var(--secondary-text);
  }

  &--chart .panel__title {
    margin-bottom: 0.75rem;
  }

  &__empty {
    margin: 0.5rem 0 0;
    font-size: 0.8rem;
    color: var(--secondary-text);
  }
}

// Series colours: amber for the main series, a quieter tone beside it.
.chart-registrations,
.chart-locations {
  --chart-color-1: var(--accent-color);
}

.chart-loans {
  --chart-color-1: var(--accent-color);
  --chart-color-2: color-mix(in srgb, var(--accent-color) 35%, var(--secondary-text));
}

// ─── Stacked share bar (rendered by StackBar) ──────────────────────
:deep(.stack__bar) {
  display: flex;
  gap: 3px;
  height: 14px;
  border-radius: 999px;
  overflow: hidden;
  background: color-mix(in srgb, var(--secondary-text) 10%, transparent);
}

:deep(.stack__seg) {
  min-width: 0;
  flex-grow: 0;
  flex-shrink: 0;
  transition: flex-basis 0.7s $ease-out;
}

:deep(.stack__seg--member),
:deep(.stack__seg--recent) {
  background: var(--accent-color);
}

:deep(.stack__seg--supporter),
:deep(.stack__seg--mid) {
  background: color-mix(in srgb, var(--accent-color) 50%, var(--secondary-background));
}

:deep(.stack__seg--user),
:deep(.stack__seg--idle) {
  background: color-mix(in srgb, var(--secondary-text) 35%, transparent);
}

:deep(.stack__legend) {
  display: grid;
  gap: 0.4rem;
  margin: 0.9rem 0 0;
  padding: 0;
  list-style: none;
}

:deep(.stack__entry) {
  display: grid;
  grid-template-columns: auto 1fr auto;
  align-items: center;
  gap: 0.55rem;
  font-size: 0.8rem;
}

:deep(.stack__swatch) {
  width: 9px;
  height: 9px;
  border-radius: 3px;
}

:deep(.stack__label) {
  color: var(--secondary-text);
}

:deep(.stack__value) {
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  color: var(--primary-text);
}

.status-links {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin-top: 0.9rem;
}

// The global link rule (index.scss) paints every <a> amber and outranks any
// scoped class, so the colour sits on the inner span instead.
.status-link {
  padding: 0.3rem 0.65rem;
  border-radius: 999px;
  font-size: 0.72rem;
  font-weight: 600;
  text-decoration: none;
  border: 1px solid var(--divider);
  transition: border-color 0.15s;

  &__text {
    color: var(--secondary-text);
    transition: color 0.15s;
  }

  &:hover {
    border-color: var(--secondary-text);

    .status-link__text {
      color: var(--primary-text);
    }
  }

  &--amber {
    border-color: color-mix(in srgb, var(--accent-color) 40%, transparent);
    background: $accent-soft;

    .status-link__text {
      color: $accent;
    }
  }
}

// ─── Key figures ───────────────────────────────────────────────────
.figures {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  margin: 0;
  border-top: 1px solid var(--divider);
  border-bottom: 1px solid var(--divider);

  &__item {
    padding: 0.9rem 0.25rem;
    text-align: center;

    & + & {
      border-left: 1px solid var(--divider);
    }

    dt {
      font-size: 0.7rem;
      color: var(--secondary-text);
    }

    dd {
      margin: 0 0 0.2rem;
      font-size: 1.55rem;
      font-weight: 800;
      letter-spacing: -0.04em;
      font-variant-numeric: tabular-nums;
      color: var(--primary-text);

      small {
        font-size: 0.75rem;
        font-weight: 600;
        letter-spacing: 0;
        color: var(--secondary-text);
      }
    }

    display: flex;
    flex-direction: column-reverse;
    // Numbers line up at the top, however tall the line under them is.
    justify-content: flex-end;

    &--warn dd {
      color: var(--error-text);
    }
  }

  &__note {
    margin: -0.35rem 0 0;
    font-size: 0.68rem;
    color: var(--secondary-text);
    text-align: center;
  }
}

// ─── Top vs. Ladenhüter ────────────────────────────────────────────
.duel {
  display: grid;
  gap: 0.75rem;

  &__toggle {
    display: flex;
    gap: 0.35rem;
  }

  &__tab {
    flex: 1;
    padding: 0.55rem;
    border-radius: 12px;
    border: 1px solid var(--divider);
    background: none;
    color: var(--secondary-text);
    font: inherit;
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;
    transition:
      background 0.2s,
      color 0.2s,
      border-color 0.2s;

    &.is-active {
      color: var(--primary-text);
      background: var(--secondary-background);
      border-color: color-mix(in srgb, var(--accent-color) 45%, var(--divider));
    }

    &:focus-visible {
      outline: 2px solid $accent;
      outline-offset: 2px;
    }
  }

  &__side {
    display: none;

    &.is-shown {
      display: block;
      animation: rise 0.35s $ease-out both;
    }
  }

  // Wide screens: both sides at once, the shelf warmers set back a little.
  @media (min-width: $bp-md) {
    grid-template-columns: 1.1fr 1fr;
    align-items: start;

    &__toggle {
      display: none;
    }

    &__side,
    &__side.is-shown {
      display: block;
      animation: none;
    }

    &__side--shelf {
      margin-top: 2.25rem;
      background: transparent;
      border-style: dashed;
    }
  }
}

.rank,
.dust,
.queue {
  margin: 0;
  padding: 0;
  list-style: none;
}

.rank__item {
  display: grid;
  grid-template-columns: 1.6rem 1fr auto;
  align-items: center;
  gap: 0.65rem;
  padding: 0.5rem 0;

  & + & {
    border-top: 1px solid color-mix(in srgb, var(--divider) 60%, transparent);
  }

  &:first-child .rank__pos {
    color: $accent;
    font-size: 1.35rem;
  }
}

.rank__pos {
  font-size: 1.05rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  color: color-mix(in srgb, var(--secondary-text) 70%, transparent);
  text-align: right;
}

.rank__main {
  display: grid;
  gap: 0.3rem;
  min-width: 0;
}

// Game links: colour on the inner span, see .status-link.
.rank__link,
.dust__link,
.queue__link {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 0.85rem;
  font-weight: 600;
  text-decoration: none;
}

.rank__title,
.dust__title,
.queue__title {
  color: var(--primary-text);
  transition: color 0.15s;

  .rank__link:hover &,
  .dust__link:hover &,
  .queue__link:hover & {
    color: $accent;
  }
}

.rank__bar {
  height: 4px;
  border-radius: 999px;
  background: color-mix(in srgb, var(--secondary-text) 10%, transparent);
  overflow: hidden;
}

.rank__bar-fill {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: $accent;
  transform-origin: left center;
  transition: transform 0.7s $ease-out;
}

.rank__value,
.queue__value {
  font-size: 0.72rem;
  font-weight: 600;
  color: var(--secondary-text);
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

.dust__item {
  display: grid;
  grid-template-columns: auto 1fr;
  align-items: start;
  gap: 0.7rem;
  padding: 0.5rem 0;

  & + & {
    border-top: 1px dashed color-mix(in srgb, var(--divider) 80%, transparent);
  }
}

.dust__mark {
  width: 9px;
  height: 9px;
  margin-top: 0.35rem;
  border-radius: 50%;
  border: 2px solid color-mix(in srgb, var(--secondary-text) 55%, transparent);

  &--never {
    border-color: var(--error-text);
    background: var(--error-muted);
  }
}

.dust__main {
  display: grid;
  gap: 0.1rem;
  min-width: 0;
}

.dust__meta {
  font-size: 0.72rem;
  color: var(--secondary-text);
}

.queue__item {
  display: grid;
  grid-template-columns: 1fr auto auto;
  align-items: center;
  gap: 0.6rem;
  padding: 0.5rem 0;

  & + & {
    border-top: 1px solid color-mix(in srgb, var(--divider) 60%, transparent);
  }
}

// One dot per waiting member (up to six) — the length of the queue at a glance.
.queue__dots {
  display: flex;
  gap: 3px;
}

.queue__dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: $accent;

  &:nth-child(n + 4) {
    opacity: 0.55;
  }
}

// ─── Bestand ───────────────────────────────────────────────────────
.figures--ledger .figures__item {
  gap: 0.15rem;
}

.figures__sub {
  order: -1;
  font-size: 0.66rem;
  color: var(--secondary-text);
  font-variant-numeric: tabular-nums;
}

// The chip sits under the number like the "neu" lines beside it.
.figures__item :deep(.figures__delta) {
  order: -1;
  justify-content: center;
  font-size: 0.66rem;
}

:deep(.stack__seg--cond-new),
:deep(.stack__seg--ret-good) {
  background: var(--accent-color);
}

:deep(.stack__seg--cond-very-good) {
  background: color-mix(in srgb, var(--accent-color) 75%, var(--secondary-background));
}

:deep(.stack__seg--cond-good),
:deep(.stack__seg--ret-worn) {
  background: color-mix(in srgb, var(--accent-color) 50%, var(--secondary-background));
}

:deep(.stack__seg--cond-review),
:deep(.stack__seg--ret-unknown) {
  background: color-mix(in srgb, var(--secondary-text) 45%, transparent);
}

:deep(.stack__seg--cond-damaged),
:deep(.stack__seg--ret-damaged) {
  background: var(--error-text);
}

:deep(.stack__seg--cond-locked) {
  background: color-mix(in srgb, var(--secondary-text) 22%, transparent);
}

.panel__count {
  display: inline-grid;
  place-items: center;
  min-width: 1.35rem;
  height: 1.35rem;
  margin-left: 0.35rem;
  padding: 0 0.35rem;
  border-radius: 999px;
  font-size: 0.7rem;
  font-weight: 800;
  vertical-align: 0.08em;
  color: var(--error-text);
  background: var(--error-muted);
}

.panel__more {
  margin: 0.6rem 0 0;
  font-size: 0.72rem;
  color: var(--secondary-text);
}

.blocked {
  margin: 0;
  padding: 0;
  list-style: none;
}

.blocked__item {
  display: grid;
  grid-template-columns: 1fr auto;
  align-items: center;
  gap: 0.6rem;
  padding: 0.5rem 0;

  & + & {
    border-top: 1px solid color-mix(in srgb, var(--divider) 60%, transparent);
  }
}

.blocked__link {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 0.85rem;
  font-weight: 600;
  text-decoration: none;
}

.blocked__title {
  color: var(--primary-text);
  transition: color 0.15s;

  .blocked__link:hover & {
    color: $accent;
  }
}

// Why a game can't be borrowed — from "back soon" to "needs a copy".
.reason {
  padding: 0.15rem 0.5rem;
  border-radius: 999px;
  font-size: 0.66rem;
  font-weight: 700;
  white-space: nowrap;
  color: var(--secondary-text);
  background: color-mix(in srgb, var(--secondary-text) 12%, transparent);

  &--review {
    color: $accent;
    background: $accent-soft;
  }

  &--damaged {
    color: var(--error-text);
    background: var(--error-muted);
  }

  &--no_copy {
    color: var(--primary-text);
    background: transparent;
    box-shadow: inset 0 0 0 1px var(--divider);
  }
}

.rank--damage {
  .rank__bar-fill {
    background: var(--error-text);
  }

  .rank__item:first-child .rank__pos {
    color: var(--error-text);
  }
}

// ─── Newsletter (Mitglieder) ───────────────────────────────────────
// Third panel beside the pair: full width, its parts side by side when wide.
.newsletter {
  display: grid;
  gap: 0.75rem;

  .panel__hint {
    margin-bottom: 0;
  }

  .panel__more {
    margin-top: 0.4rem;
  }

  .status-links {
    margin-top: 0.6rem;
  }

  @media (min-width: $bp-md) {
    grid-template-columns: 1fr 1.2fr 1fr;
    align-items: center;
    gap: 1.5rem;
  }

  @media (min-width: $bp-lg) {
    grid-column: 1 / -1;
  }
}

// ─── Finanzen & Tokens ─────────────────────────────────────────────
.chart-finance {
  --chart-color-1: var(--accent-color);
  --chart-color-2: color-mix(in srgb, var(--accent-color) 35%, var(--secondary-text));
}

.figures__item--net dd {
  color: $accent;
}

// A small receipt: labels left, amounts right in tabular figures.
.bill {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
}

.bill__row {
  display: grid;
  grid-template-columns: 1fr auto auto;
  align-items: baseline;
  gap: 0.75rem;
  padding: 0.45rem 0;
  font-size: 0.85rem;

  & + & {
    border-top: 1px dashed color-mix(in srgb, var(--divider) 70%, transparent);
  }

  &--minus .bill__amount {
    color: var(--secondary-text);
  }
}

// Same weight as ".bill__row + .bill__row" above, and later, so its line wins.
.bill .bill__row--total {
  margin-top: 0.25rem;
  border-top: 1px solid var(--primary-text);
  font-weight: 800;

  .bill__amount {
    color: $accent;
  }
}

.bill__label {
  color: var(--primary-text);
}

.bill__count {
  font-size: 0.75rem;
  color: var(--secondary-text);
  font-variant-numeric: tabular-nums;
}

.bill__amount {
  grid-column: 3;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  text-align: right;
  color: var(--primary-text);
}

:deep(.stack__seg--spend-borrow) {
  background: var(--accent-color);
}

:deep(.stack__seg--spend-extension) {
  background: color-mix(in srgb, var(--accent-color) 70%, var(--secondary-background));
}

:deep(.stack__seg--spend-reservation) {
  background: color-mix(in srgb, var(--accent-color) 42%, var(--secondary-background));
}

:deep(.stack__seg--spend-late-fee) {
  background: color-mix(in srgb, var(--error-text) 60%, var(--secondary-background));
}

:deep(.stack__seg--spend-deposit-forfeit) {
  background: var(--error-text);
}

.circulating {
  display: grid;
  gap: 0.75rem;

  .panel__hint {
    margin-bottom: 0;
  }

  @media (min-width: $bp-md) {
    grid-template-columns: 1.2fr 1fr 1fr;
    align-items: center;
    gap: 1.5rem;
  }

  @media (min-width: $bp-lg) {
    grid-column: 1 / -1;
  }
}

.circulating__bonus {
  color: var(--secondary-text);
}

.circulating__value {
  margin: 0.35rem 0 0;
  font-size: 0.8rem;
  font-weight: 700;
  color: $accent;
}

// ─── States ────────────────────────────────────────────────────────
.stats-skeleton {
  display: grid;
  gap: 1rem;

  &__lead {
    height: 210px;
    border-radius: $radius;
  }

  &__row {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 0.75rem;
  }

  &__kpi {
    height: 110px;
    border-radius: 14px;
  }

  &__chart {
    height: 260px;
    border-radius: $radius;
  }
}

.stats-error {
  display: grid;
  justify-items: center;
  gap: 0.9rem;
  padding: 3rem 1rem;
  text-align: center;
  color: var(--secondary-text);
}

.stats-footnote {
  margin: 1.5rem 0 0;
  font-size: 0.68rem;
  text-align: center;
  color: var(--secondary-text);

  @media (min-width: $bp-lg) {
    grid-column: 1 / -1;
  }
}
</style>
