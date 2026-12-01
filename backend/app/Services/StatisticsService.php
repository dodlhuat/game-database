<?php

namespace App\Services;

use App\Models\Copy;
use App\Models\MembershipPayment;
use App\Models\TokenLot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Aggregated, anonymous figures for the admin statistics page.
 *
 * Definitions used throughout:
 * - Periods are whole days in app time (UTC), from the start of the first
 *   day up to the end of today. The previous period is the same number of
 *   days right before it; the "all" range has none.
 * - A registration is a non-admin account created in the period, including
 *   accounts that were deleted or anonymized later.
 * - A loan is a booking whose start_date falls in the period and that was
 *   not cancelled. "Single" loans are game loans outside a package; a
 *   package loan counts once. Top games count every game loan, including
 *   the games inside a package.
 * - An active member is an ACTIVE, non-anonymized, non-admin account seen
 *   within the last ACTIVE_WINDOW_DAYS days. It is a snapshot of today.
 * - Only counts and game titles leave this class, never user data.
 */
final class StatisticsService
{
    /** Range key => number of days, null for everything. */
    public const RANGES = ['30d' => 30, '90d' => 90, '365d' => 365, 'all' => null];

    public const DEFAULT_RANGE = '90d';

    public const ACTIVE_WINDOW_DAYS = 90;

    private const LIST_LIMIT = 10;

    /** Tokens taken for using the library, by what they paid for. */
    private const SPENDING_TYPES = ['BORROW', 'EXTENSION', 'RESERVATION', 'LATE_FEE', 'DEPOSIT_FORFEIT'];

    private const CACHE_MINUTES = 10;

    private const ROLES = ['USER', 'SUPPORTER', 'MEMBER'];

    private const STATUSES = ['PENDING', 'ACTIVE', 'SUSPENDED', 'REJECTED'];

    /** @return array<string, mixed> */
    public function forRange(string $range): array
    {
        /** @var array<string, mixed> */
        return Cache::remember(
            "admin-statistics:{$range}",
            now()->addMinutes(self::CACHE_MINUTES),
            fn (): array => $this->build($range),
        );
    }

    /** @return array<string, mixed> */
    private function build(string $range): array
    {
        $days = self::RANGES[$range];
        $end = CarbonImmutable::tomorrow();
        $start = $days === null ? $this->firstActivityDay() : $end->subDays($days);
        $previous = $days === null ? null : [$start->subDays($days), $start];
        $bucket = match ($range) {
            '30d' => 'day',
            '90d' => 'week',
            default => 'month',
        };

        return [
            'range' => $range,
            'from' => $start->toDateString(),
            'to' => $end->subDay()->toDateString(),
            'previous_from' => $previous ? $previous[0]->toDateString() : null,
            'previous_to' => $previous ? $previous[1]->subDay()->toDateString() : null,
            'bucket' => $bucket,
            'generated_at' => now()->toIso8601String(),
            'kpis' => [
                'registrations' => [
                    'value' => $this->registrations($start, $end)->count(),
                    'previous' => $previous ? $this->registrations(...$previous)->count() : null,
                ],
                'loans' => [
                    'value' => $this->loanCount($start, $end),
                    'previous' => $previous ? $this->loanCount(...$previous) : null,
                ],
                'active_members' => [
                    'value' => $this->activeMembers(self::ACTIVE_WINDOW_DAYS),
                    'previous' => null,
                ],
                'utilization' => [
                    'value' => $this->utilization(),
                    'previous' => null,
                ],
            ],
            'members' => [
                'registrations_series' => $this->series($this->registrations($start, $end), 'users.created_at', $start, $end, $bucket),
                'by_role' => $this->countBy($this->realMembers()->where('status', 'ACTIVE'), 'role', self::ROLES),
                'status' => $this->countBy($this->realMembers(), 'status', self::STATUSES),
                'activity' => $this->activity(),
                'newsletter' => $this->newsletter($start, $end),
            ],
            'finance' => $this->finance($start, $end, $previous, $bucket),
            'token_flow' => $this->tokenFlow($start, $end),
            'loans' => [
                'series' => [
                    'single' => $this->series($this->singleLoans($start, $end), 'loans.start_date', $start, $end, $bucket),
                    'package' => $this->series($this->packageLoans($start, $end), 'package_loans.start_date', $start, $end, $bucket),
                ],
                'avg_duration_days' => $this->averageDurationDays($start, $end),
                'extension_rate' => $this->extensionRate($start, $end),
                'overdue_rate' => $this->overdueRate($start, $end),
                'top_games' => $this->topGames($start, $end),
                'shelf_warmers' => $this->shelfWarmers(),
                'most_reserved' => $this->mostReserved(),
                'by_location' => $this->byLocation($start, $end),
            ],
            'inventory' => [
                'games' => [
                    'value' => $this->activeGames()->count(),
                    'added' => $this->createdIn('games', $start, $end)->where('is_active', true)->count(),
                    'added_previous' => $previous ? $this->createdIn('games', ...$previous)->where('is_active', true)->count() : null,
                ],
                'copies' => [
                    'value' => DB::table('copies')->count(),
                    'added' => $this->createdIn('copies', $start, $end)->count(),
                    'added_previous' => $previous ? $this->createdIn('copies', ...$previous)->count() : null,
                ],
                'by_condition' => $this->countBy(DB::table('copies'), 'condition', Copy::CONDITIONS),
                'unavailable_games' => $this->unavailableGames(),
                'damage_reports' => [
                    'value' => $this->createdIn('damage_reports', $start, $end)->count(),
                    'previous' => $previous ? $this->createdIn('damage_reports', ...$previous)->count() : null,
                ],
                'return_conditions' => $this->returnConditions($start, $end),
                'most_damaged' => $this->mostDamaged($start, $end),
            ],
        ];
    }

    // ── Members ────────────────────────────────────────────────────────

    private function registrations(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return DB::table('users')
            ->where('role', '!=', 'ADMIN')
            ->where('created_at', '>=', $start->toDateTimeString())
            ->where('created_at', '<', $end->toDateTimeString());
    }

    /** Current, real accounts: not deleted, not anonymized, not admins. */
    private function realMembers(): Builder
    {
        return DB::table('users')
            ->whereNull('deleted_at')
            ->whereNull('anonymized_at')
            ->where('role', '!=', 'ADMIN');
    }

    private function activeMembers(int $withinDays): int
    {
        return $this->realMembers()
            ->where('status', 'ACTIVE')
            ->where('last_seen_at', '>=', CarbonImmutable::now()->subDays($withinDays)->toDateTimeString())
            ->count();
    }

    /**
     * Active accounts by when they were last seen. The 30- and 90-day
     * figures are cumulative; inactive is everyone not seen within 90 days.
     *
     * @return array{last_30d: int, last_90d: int, inactive: int}
     */
    private function activity(): array
    {
        $total = $this->realMembers()->where('status', 'ACTIVE')->count();
        $last90 = $this->activeMembers(90);

        return [
            'last_30d' => $this->activeMembers(30),
            'last_90d' => $last90,
            'inactive' => $total - $last90,
        ];
    }

    /**
     * Opt-ins among active members today, and the issues sent in the period.
     *
     * @return array{opted_in: int, opt_in_rate: float|null, sent: int, recipients: int}
     */
    private function newsletter(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $members = $this->realMembers()->where('status', 'ACTIVE');
        $optedIn = (clone $members)->where('newsletter_opt_in', true)->count();
        $sent = DB::table('newsletters')
            ->whereNotNull('sent_at')
            ->where('sent_at', '>=', $start->toDateTimeString())
            ->where('sent_at', '<', $end->toDateTimeString());

        return [
            'opted_in' => $optedIn,
            'opt_in_rate' => $this->ratio($optedIn, $members->count()),
            'sent' => (clone $sent)->count(),
            'recipients' => (int) $sent->sum('recipient_count'),
        ];
    }

    // ── Loans ──────────────────────────────────────────────────────────

    /** Every game loan that was not cancelled, inside a package or not. */
    private function gameLoans(): Builder
    {
        return DB::table('loans')->whereNull('loans.cancelled_at');
    }

    private function singleLoans(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return $this->gameLoans()
            ->whereNull('loans.package_loan_id')
            ->where('loans.start_date', '>=', $start->toDateString())
            ->where('loans.start_date', '<', $end->toDateString());
    }

    private function packageLoans(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return DB::table('package_loans')
            ->whereNull('cancelled_at')
            ->where('start_date', '>=', $start->toDateString())
            ->where('start_date', '<', $end->toDateString());
    }

    private function loanCount(CarbonImmutable $start, CarbonImmutable $end): int
    {
        return $this->singleLoans($start, $end)->count() + $this->packageLoans($start, $end)->count();
    }

    /** Game loans that came back in the period. */
    private function returnedLoans(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return $this->gameLoans()
            ->where('loans.status', 'RETURNED')
            ->where('loans.returned_at', '>=', $start->toDateTimeString())
            ->where('loans.returned_at', '<', $end->toDateTimeString());
    }

    /** Share of borrowable copies that are out right now. */
    private function utilization(): ?float
    {
        $out = Copy::query()->whereHas('activeLoans')->count();
        $available = Copy::query()
            ->whereIn('condition', Copy::APPROVED_CONDITIONS)
            ->whereDoesntHave('activeLoans')
            ->count();

        return $this->ratio($out, $out + $available);
    }

    private function averageDurationDays(CarbonImmutable $start, CarbonImmutable $end): ?float
    {
        $seconds = match (DB::connection()->getDriverName()) {
            'sqlite' => '(julianday(loans.returned_at) - julianday(loans.handed_out_at)) * 86400',
            default => 'TIMESTAMPDIFF(SECOND, loans.handed_out_at, loans.returned_at)',
        };

        $average = $this->returnedLoans($start, $end)
            ->whereNotNull('loans.handed_out_at')
            // Loans older than handout tracking got their creation time as
            // handout; a back-dated one would come out negative.
            ->whereColumn('loans.returned_at', '>=', 'loans.handed_out_at')
            ->selectRaw("AVG({$seconds}) as average")
            ->value('average');

        return is_numeric($average) ? round((float) $average / 86400, 1) : null;
    }

    /** Share of single loans started in the period that were extended. */
    private function extensionRate(CarbonImmutable $start, CarbonImmutable $end): ?float
    {
        $total = $this->singleLoans($start, $end)->count();
        $extended = $this->singleLoans($start, $end)
            ->whereExists(fn (Builder $q) => $q->from('extensions')
                ->whereColumn('extensions.loan_id', 'loans.id')
                ->where('extensions.status', 'APPROVED'))
            ->count();

        return $this->ratio($extended, $total);
    }

    /** Share of loans returned in the period that came back after the due date. */
    private function overdueRate(CarbonImmutable $start, CarbonImmutable $end): ?float
    {
        $total = $this->returnedLoans($start, $end)->count();
        $late = $this->returnedLoans($start, $end)
            ->whereRaw('DATE(loans.returned_at) > loans.due_date')
            ->count();

        return $this->ratio($late, $total);
    }

    /** @return list<array{game_id: int, title: string, slug: string, count: int}> */
    private function topGames(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return array_values($this->gameLoans()
            ->join('copies', 'copies.id', '=', 'loans.copy_id')
            ->join('games', 'games.id', '=', 'copies.game_id')
            ->where('loans.start_date', '>=', $start->toDateString())
            ->where('loans.start_date', '<', $end->toDateString())
            ->groupBy('games.id', 'games.title', 'games.slug')
            ->orderByDesc('total')
            ->orderBy('games.title')
            ->limit(self::LIST_LIMIT)
            ->get(['games.id', 'games.title', 'games.slug', DB::raw('COUNT(*) as total')])
            ->map(fn (object $row): array => [
                'game_id' => $this->int($row, 'id'),
                'title' => $this->string($row, 'title'),
                'slug' => $this->string($row, 'slug'),
                'count' => $this->int($row, 'total'),
            ])
            ->all());
    }

    /**
     * Active games with a borrowable copy whose last loan lies furthest
     * back. Never-borrowed games come first, oldest additions first. This
     * looks at all time, independent of the selected range.
     *
     * @return list<array{game_id: int, title: string, slug: string, last_loan_at: string|null, added_at: string|null}>
     */
    private function shelfWarmers(): array
    {
        $lastLoans = $this->gameLoans()
            ->join('copies', 'copies.id', '=', 'loans.copy_id')
            ->groupBy('copies.game_id')
            ->select('copies.game_id', DB::raw('MAX(loans.start_date) as last_loan_at'));

        return array_values(DB::table('games')
            ->leftJoinSub($lastLoans, 'last_loans', 'last_loans.game_id', '=', 'games.id')
            ->where('games.is_active', true)
            ->whereExists(fn (Builder $q) => $q->from('copies')
                ->whereColumn('copies.game_id', 'games.id')
                ->whereIn('copies.condition', Copy::APPROVED_CONDITIONS))
            ->orderByRaw('last_loan_at IS NOT NULL')
            ->orderBy('last_loan_at')
            ->orderBy('games.created_at')
            ->orderBy('games.id')
            ->limit(self::LIST_LIMIT)
            ->get(['games.id', 'games.title', 'games.slug', 'games.created_at', 'last_loan_at'])
            ->map(fn (object $row): array => [
                'game_id' => $this->int($row, 'id'),
                'title' => $this->string($row, 'title'),
                'slug' => $this->string($row, 'slug'),
                'last_loan_at' => $this->dateOrNull($row, 'last_loan_at'),
                'added_at' => $this->dateOrNull($row, 'created_at'),
            ])
            ->all());
    }

    /** @return list<array{game_id: int, title: string, slug: string, waiting: int}> */
    private function mostReserved(): array
    {
        return array_values(DB::table('reservations')
            ->join('games', 'games.id', '=', 'reservations.game_id')
            ->groupBy('games.id', 'games.title', 'games.slug')
            ->orderByDesc('waiting')
            ->orderBy('games.title')
            ->limit(self::LIST_LIMIT)
            ->get(['games.id', 'games.title', 'games.slug', DB::raw('COUNT(*) as waiting')])
            ->map(fn (object $row): array => [
                'game_id' => $this->int($row, 'id'),
                'title' => $this->string($row, 'title'),
                'slug' => $this->string($row, 'slug'),
                'waiting' => $this->int($row, 'waiting'),
            ])
            ->all());
    }

    /**
     * Single and package loans per pickup location. Loans without a
     * location (handed over directly) have a null location.
     *
     * @return list<array{location_id: int|null, location: string|null, count: int}>
     */
    private function byLocation(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $counts = [];
        $queries = [
            'loans.pickup_location_id' => $this->singleLoans($start, $end),
            'package_loans.pickup_location_id' => $this->packageLoans($start, $end),
        ];

        foreach ($queries as $column => $query) {
            $rows = $query
                ->groupBy($column)
                ->get([$column.' as location_id', DB::raw('COUNT(*) as total')]);

            foreach ($rows as $row) {
                $id = $row->location_id === null ? null : $this->int($row, 'location_id');
                $key = $id ?? 0;
                $counts[$key] = ['id' => $id, 'count' => ($counts[$key]['count'] ?? 0) + $this->int($row, 'total')];
            }
        }

        /** @var array<int, string> $names soft-deleted locations keep their name */
        $names = DB::table('pickup_locations')
            ->whereIn('id', array_filter(array_column($counts, 'id')))
            ->pluck('name', 'id')
            ->all();

        $result = array_map(fn (array $entry): array => [
            'location_id' => $entry['id'],
            'location' => $entry['id'] === null ? null : ($names[$entry['id']] ?? null),
            'count' => $entry['count'],
        ], array_values($counts));

        usort($result, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return $result;
    }

    // ── Inventory ──────────────────────────────────────────────────────

    private function activeGames(): Builder
    {
        return DB::table('games')->where('is_active', true);
    }

    /** Rows of a table created in the period. */
    private function createdIn(string $table, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return DB::table($table)
            ->where("{$table}.created_at", '>=', $start->toDateTimeString())
            ->where("{$table}.created_at", '<', $end->toDateTimeString());
    }

    /**
     * Active games no member can borrow: without any copy in an approved
     * condition. The reason is the most hopeful state among its copies:
     * in review (back soon), damaged, locked, or no copy at all.
     *
     * @return array{total: int, games: list<array{game_id: int, title: string, slug: string, reason: string}>}
     */
    private function unavailableGames(): array
    {
        $query = $this->activeGames()->whereNotExists(fn (Builder $q) => $q->from('copies')
            ->whereColumn('copies.game_id', 'games.id')
            ->whereIn('copies.condition', Copy::APPROVED_CONDITIONS));

        $total = (clone $query)->count();
        $games = $query
            ->orderBy('games.title')
            ->limit(self::LIST_LIMIT)
            ->get(['games.id', 'games.title', 'games.slug']);

        /** @var array<int, list<string>> $conditions */
        $conditions = [];
        foreach (DB::table('copies')->whereIn('game_id', $games->pluck('id'))->get(['game_id', 'condition']) as $copy) {
            $conditions[$this->int($copy, 'game_id')][] = $this->string($copy, 'condition');
        }

        return [
            'total' => $total,
            'games' => array_values($games->map(function (object $row) use ($conditions): array {
                $own = $conditions[$this->int($row, 'id')] ?? [];

                return [
                    'game_id' => $this->int($row, 'id'),
                    'title' => $this->string($row, 'title'),
                    'slug' => $this->string($row, 'slug'),
                    'reason' => match (true) {
                        in_array('REVIEW', $own, true) => 'REVIEW',
                        in_array('DAMAGED', $own, true) => 'DAMAGED',
                        $own !== [] => 'LOCKED',
                        default => 'NO_COPY',
                    },
                ];
            })->all()),
        ];
    }

    /**
     * Condition stated when loans came back in the period (by the member
     * or an admin; required on every return). Only older loans have none:
     * UNKNOWN.
     *
     * @return array<string, int>
     */
    private function returnConditions(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $counts = $this->countBy(
            $this->returnedLoans($start, $end)->whereNotNull('loans.return_condition'),
            'loans.return_condition',
            ['GOOD', 'WORN', 'DAMAGED'],
        );
        $counts['UNKNOWN'] = $this->returnedLoans($start, $end)->whereNull('loans.return_condition')->count();

        return $counts;
    }

    /**
     * Games with the most damage reports in the period.
     *
     * @return list<array{game_id: int, title: string, slug: string, count: int}>
     */
    private function mostDamaged(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return array_values($this->createdIn('damage_reports', $start, $end)
            ->join('loans', 'loans.id', '=', 'damage_reports.loan_id')
            ->join('copies', 'copies.id', '=', 'loans.copy_id')
            ->join('games', 'games.id', '=', 'copies.game_id')
            ->groupBy('games.id', 'games.title', 'games.slug')
            ->orderByDesc('total')
            ->orderBy('games.title')
            ->limit(5)
            ->get(['games.id', 'games.title', 'games.slug', DB::raw('COUNT(*) as total')])
            ->map(fn (object $row): array => [
                'game_id' => $this->int($row, 'id'),
                'title' => $this->string($row, 'title'),
                'slug' => $this->string($row, 'slug'),
                'count' => $this->int($row, 'total'),
            ])
            ->all());
    }

    // ── Finance ────────────────────────────────────────────────────────
    //
    // All amounts in cents, gross (Mollie fees are not known here), EUR.
    // Revenue counts by payment date (captured_at) and includes payments
    // refunded later; their refund is taken off the same period. A Mollie
    // refund or chargeback only flips the status, without the amount, so a
    // partial refund counts as a full one. Duplicate membership payments are
    // never revenue: they are refunded (or still waiting for it). Payouts
    // for membership cancellations count on the day they were paid out.

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $previous
     * @return array<string, mixed>
     */
    private function finance(CarbonImmutable $start, CarbonImmutable $end, ?array $previous, string $bucket): array
    {
        $memberships = $this->paidIn('membership_payments', $start, $end);
        $byType = [];
        foreach ([MembershipPayment::TYPE_MEMBER, MembershipPayment::TYPE_SUPPORTER, MembershipPayment::TYPE_RENEWAL] as $type) {
            $ofType = (clone $memberships)->where('type', $type);
            $byType[$type] = ['count' => (clone $ofType)->count(), 'cents' => $this->cents($ofType)];
        }

        $tokens = $this->paidIn('token_purchases', $start, $end);
        $openDuplicates = DB::table('membership_payments')->where('status', MembershipPayment::STATUS_DUPLICATE);
        $openCancellations = DB::table('membership_cancellations')->where('status', 'REQUESTED');

        return [
            'currency' => 'EUR',
            'net_cents' => $this->netCents($start, $end),
            'previous_net_cents' => $previous ? $this->netCents(...$previous) : null,
            'memberships' => [
                'by_type' => $byType,
                'gross_cents' => $this->cents($memberships),
                'refunded_cents' => $this->cents((clone $memberships)->where('status', 'REFUNDED')),
            ],
            'tokens' => [
                'count' => (clone $tokens)->count(),
                'tokens' => (int) (clone $tokens)->sum('token_amount'),
                'gross_cents' => $this->cents($tokens),
                'refunded_cents' => $this->cents((clone $tokens)->where('status', 'REFUNDED')),
            ],
            'cancellation_payouts_cents' => $this->cents($this->cancellationPayouts($start, $end), 'refund_cents'),
            'series' => [
                'memberships' => $this->series($this->paidIn('membership_payments', $start, $end), 'membership_payments.captured_at', $start, $end, $bucket, 'SUM(membership_payments.price_cents)'),
                'tokens' => $this->series($this->paidIn('token_purchases', $start, $end), 'token_purchases.captured_at', $start, $end, $bucket, 'SUM(token_purchases.price_cents)'),
            ],
            'open' => [
                'duplicates' => ['count' => (clone $openDuplicates)->count(), 'cents' => $this->cents($openDuplicates)],
                'cancellations' => ['count' => (clone $openCancellations)->count(), 'cents' => $this->cents($openCancellations, 'refund_cents')],
            ],
        ];
    }

    /**
     * Payments received in the period: completed, or completed and refunded
     * since. Failed, unpaid and duplicate payments are left out.
     *
     * @param  'membership_payments'|'token_purchases'  $table
     */
    private function paidIn(string $table, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return DB::table($table)
            ->whereIn("{$table}.status", ['COMPLETED', 'REFUNDED'])
            ->where("{$table}.captured_at", '>=', $start->toDateTimeString())
            ->where("{$table}.captured_at", '<', $end->toDateTimeString());
    }

    private function cancellationPayouts(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return DB::table('membership_cancellations')
            ->where('status', 'REFUNDED')
            ->where('refunded_at', '>=', $start->toDateTimeString())
            ->where('refunded_at', '<', $end->toDateTimeString());
    }

    /** Received, minus what was refunded of it and paid out on cancellations. */
    private function netCents(CarbonImmutable $start, CarbonImmutable $end): int
    {
        $net = 0;
        foreach (['membership_payments', 'token_purchases'] as $table) {
            $paid = $this->paidIn($table, $start, $end);
            $net += $this->cents($paid) - $this->cents((clone $paid)->where("{$table}.status", 'REFUNDED'));
        }

        return $net - $this->cents($this->cancellationPayouts($start, $end), 'refund_cents');
    }

    /** @param  literal-string  $column */
    private function cents(Builder $query, string $column = 'price_cents'): int
    {
        return (int) (clone $query)->sum($column);
    }

    // ── Tokens ─────────────────────────────────────────────────────────

    /**
     * How tokens moved in the period (positive numbers), and what is left
     * on members' accounts today. Deposit blocks and releases only hold
     * tokens and are left out. REFUND has two meanings: tokens given back
     * for a cancelled loan (with a loan, positive) lower the spending; a
     * payout on membership cancellation (no loan, negative) is "returned".
     *
     * @return array<string, mixed>
     */
    private function tokenFlow(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $sum = fn (array $types, ?callable $where = null): int => (int) $this->createdIn('token_transactions', $start, $end)
            ->whereIn('type', $types)
            ->when($where, $where)
            ->sum('amount');

        $spentByType = [];
        foreach (self::SPENDING_TYPES as $type) {
            $spentByType[$type] = -$sum([$type]);
        }
        $givenBack = $sum(['REFUND'], fn (Builder $q) => $q->whereNotNull('loan_id'));

        $lots = DB::table('token_lots')->whereNull('expired_at')->where('remaining', '>', 0);

        return [
            'purchased' => $sum(['PURCHASE']),
            'bonus_granted' => $sum(['BONUS_GRANT']),
            'spent' => array_sum($spentByType) - $givenBack,
            'spent_by_type' => $spentByType,
            'expired' => -$sum(['BONUS_EXPIRE']),
            'returned' => -$sum(['WITHDRAWAL']) - $sum(['REFUND'], fn (Builder $q) => $q->whereNull('loan_id')),
            'circulating' => [
                'normal' => (int) (clone $lots)->where('kind', TokenLot::KIND_NORMAL)->sum('remaining'),
                // Balances from before token lots: carried over without a money value
                // (no refund claims), so they are part of "normal" but not of its value.
                'legacy' => (int) (clone $lots)->where('kind', TokenLot::KIND_NORMAL)->where('source', 'LEGACY')->sum('remaining'),
                'bonus' => (int) (clone $lots)->where('kind', TokenLot::KIND_BONUS)->sum('remaining'),
                'normal_value_cents' => (int) (clone $lots)->where('kind', TokenLot::KIND_NORMAL)->sum(DB::raw('remaining * unit_cents')),
            ],
        ];
    }

    // ── Helpers ────────────────────────────────────────────────────────

    /**
     * Counts per bucket, with empty buckets filled in. The database only
     * groups by day, which every driver does the same way; weeks (ISO,
     * starting Monday) and months are folded together here.
     *
     * @param  literal-string  $column  qualified date or datetime column
     * @param  literal-string  $aggregate  what each day adds up: rows, or a SUM of cents
     * @return list<array{start: string, value: int}>
     */
    private function series(Builder $query, string $column, CarbonImmutable $start, CarbonImmutable $end, string $bucket, string $aggregate = 'COUNT(*)'): array
    {
        $perDay = $query
            ->groupByRaw("DATE({$column})")
            ->get([DB::raw("DATE({$column}) as day"), DB::raw("{$aggregate} as total")]);

        $buckets = [];
        for ($cursor = $this->bucketStart($start, $bucket); $cursor < $end; $cursor = $this->nextBucket($cursor, $bucket)) {
            $buckets[$cursor->toDateString()] = 0;
        }

        foreach ($perDay as $row) {
            $key = $this->bucketStart(CarbonImmutable::parse($this->string($row, 'day')), $bucket)->toDateString();
            if (array_key_exists($key, $buckets)) {
                $buckets[$key] += $this->int($row, 'total');
            }
        }

        return array_map(
            fn (string $day, int $value): array => ['start' => $day, 'value' => $value],
            array_keys($buckets),
            array_values($buckets),
        );
    }

    private function bucketStart(CarbonImmutable $day, string $bucket): CarbonImmutable
    {
        return match ($bucket) {
            'week' => $day->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $day->startOfMonth(),
            default => $day->startOfDay(),
        };
    }

    private function nextBucket(CarbonImmutable $cursor, string $bucket): CarbonImmutable
    {
        return match ($bucket) {
            'week' => $cursor->addWeek(),
            'month' => $cursor->addMonthNoOverflow(),
            default => $cursor->addDay(),
        };
    }

    /**
     * @param  list<string>  $keys  values that always appear, even with zero
     * @return array<string, int>
     */
    private function countBy(Builder $query, string $column, array $keys): array
    {
        $counts = array_fill_keys($keys, 0);
        $rows = $query->groupBy($column)->get(["{$column} as bucket_key", DB::raw('COUNT(*) as total')]);

        foreach ($rows as $row) {
            $counts[$this->string($row, 'bucket_key')] = $this->int($row, 'total');
        }

        return $counts;
    }

    /** First day anything happened, for the "all" range. */
    private function firstActivityDay(): CarbonImmutable
    {
        $candidates = array_filter([
            DB::table('users')->where('role', '!=', 'ADMIN')->min('created_at'),
            $this->gameLoans()->min('start_date'),
            DB::table('package_loans')->whereNull('cancelled_at')->min('start_date'),
        ], 'is_string');

        return $candidates === []
            ? CarbonImmutable::today()
            : CarbonImmutable::parse(min($candidates))->startOfDay();
    }

    private function ratio(int $part, int $whole): ?float
    {
        return $whole === 0 ? null : round($part / $whole, 3);
    }

    private function int(object $row, string $key): int
    {
        $value = $row->{$key} ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }

    private function string(object $row, string $key): string
    {
        $value = $row->{$key} ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    private function dateOrNull(object $row, string $key): ?string
    {
        $value = $row->{$key} ?? null;

        return is_string($value) ? CarbonImmutable::parse($value)->toDateString() : null;
    }
}
