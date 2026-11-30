<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property 'USER'|'SUPPORTER'|'MEMBER'|'ADMIN' $role
 * @property Carbon|null $membership_expires_at
 * @property Carbon|null $date_of_birth
 * @property int $token_debt
 * @property Carbon|null $age_confirmed_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $inactivity_notice_sent_at
 * @property Carbon|null $anonymized_at
 * @property Carbon|null $deleted_at
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'address',
        'street',
        'postal_code',
        'city',
        'date_of_birth',
        'password',
        'role',
        'status',
        'newsletter_opt_in',
        'terms_accepted_at',
        'terms_version',
        'tokens',
        'bonus_tokens',
        'tokens_blocked',
        'token_debt',
        'age_confirmed_at',
        'membership_expires_at',
        'renewal_reminder_sent_at',
        'email_verified_at',
        'last_seen_at',
        'inactivity_notice_sent_at',
        'anonymized_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
            'email_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'age_confirmed_at' => 'datetime',
            'membership_expires_at' => 'datetime',
            'renewal_reminder_sent_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'inactivity_notice_sent_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'password' => 'hashed',
            'newsletter_opt_in' => 'boolean',
            'tokens' => 'integer',
            'bonus_tokens' => 'integer',
            'tokens_blocked' => 'integer',
        ];
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Records activity for the inactive-account cleanup. Any sign of life
     * also cancels a pending deletion notice. Throttled to once a day so
     * /auth/me on every page load doesn't write each time.
     */
    public function markSeen(): void
    {
        if ($this->inactivity_notice_sent_at === null
            && $this->last_seen_at !== null
            && $this->last_seen_at->gt(now()->subDay())) {
            return;
        }

        $this->forceFill([
            'last_seen_at' => now(),
            'inactivity_notice_sent_at' => null,
        ])->saveQuietly();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'ADMIN';
    }

    public function isActive(): bool
    {
        return $this->status === 'ACTIVE';
    }

    public function isRegisteredUser(): bool
    {
        return $this->role === 'USER';
    }

    public function isMember(): bool
    {
        return $this->role === 'MEMBER'
            && $this->membership_expires_at !== null
            && $this->membership_expires_at->isFuture();
    }

    public function isSupporter(): bool
    {
        return $this->role === 'SUPPORTER'
            && $this->membership_expires_at !== null
            && $this->membership_expires_at->isFuture();
    }

    public function hasEnoughTokens(int $cost): bool
    {
        return $this->totalTokens() >= $cost;
    }

    /** Normal plus bonus tokens. */
    public function totalTokens(): int
    {
        return $this->tokens + $this->bonus_tokens;
    }

    public function freeTokens(): int
    {
        return max(0, $this->totalTokens() - $this->tokens_blocked);
    }

    /** An unpaid late fee: no borrowing, reserving or extending until it is settled. */
    public function hasTokenDebt(): bool
    {
        return $this->token_debt > 0;
    }

    public function hasEnoughFreeTokens(int $cost): bool
    {
        return $this->freeTokens() >= $cost;
    }

    // Relations

    /** @return HasMany<TokenLot, $this> */
    public function bonusLots(): HasMany
    {
        return $this->hasMany(TokenLot::class)
            ->where('kind', TokenLot::KIND_BONUS)
            ->where('remaining', '>', 0)
            ->whereNull('expired_at')
            ->orderBy('expires_at')
            ->orderBy('id');
    }

    /**
     * Restricted pickup locations this user was given access to.
     *
     * @return BelongsToMany<PickupLocation, $this>
     */
    public function pickupLocations(): BelongsToMany
    {
        return $this->belongsToMany(PickupLocation::class)->withTimestamps();
    }

    /** @return HasMany<EmailLog, $this> */
    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    /** @return HasMany<Loan, $this> */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /** @return HasMany<PackageLoan, $this> */
    public function packageLoans(): HasMany
    {
        return $this->hasMany(PackageLoan::class);
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** @return HasMany<Favorite, $this> */
    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /** @return HasMany<DamageReport, $this> */
    public function damageReports(): HasMany
    {
        return $this->hasMany(DamageReport::class);
    }

    /** @return HasMany<TokenTransaction, $this> */
    public function tokenTransactions(): HasMany
    {
        return $this->hasMany(TokenTransaction::class);
    }

    /** @return HasMany<TokenPurchase, $this> */
    public function tokenPurchases(): HasMany
    {
        return $this->hasMany(TokenPurchase::class);
    }
}
