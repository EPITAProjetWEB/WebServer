<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Cashier\Billable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $disabled_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int $free_ai_requests
 * @property int $ai_credits
 * @property string|null $stripe_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The permission codes granted to the user, memoized for the current instance.
     *
     * @var Collection<int, string>|null
     */
    protected ?Collection $resolvedPermissionCodes = null;

    /**
     * Give every new account the configured free AI requests.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->free_ai_requests ??= (int) config('billing.free_ai_requests');
            $user->ai_credits ??= 0;
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'disabled_at' => 'datetime',
            'password' => 'hashed',
            'free_ai_requests' => 'integer',
            'ai_credits' => 'integer',
        ];
    }

    /**
     * Determine whether an administrator has disabled the account.
     */
    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    /**
     * Disable the account so the user can no longer sign in or use the application.
     */
    public function disable(): void
    {
        $this->forceFill(['disabled_at' => now()])->save();
    }

    /**
     * Re-enable a disabled account.
     */
    public function enable(): void
    {
        $this->forceFill(['disabled_at' => null])->save();
    }

    /**
     * Get the documents owned by the user.
     *
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * Get the profiles assigned to the user.
     *
     * @return BelongsToMany<Profile, $this>
     */
    public function profiles(): BelongsToMany
    {
        return $this->belongsToMany(Profile::class)->withTimestamps();
    }

    /**
     * Get the user's purchases (credit packs and subscription payments).
     *
     * @return HasMany<Purchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /**
     * Get every movement of the user's AI balances, AI requests included.
     *
     * @return HasMany<AiCreditMovement, $this>
     */
    public function aiCreditMovements(): HasMany
    {
        return $this->hasMany(AiCreditMovement::class);
    }

    /**
     * Determine whether the user has the profile with the given code.
     */
    public function hasProfile(string $code): bool
    {
        return $this->profiles()->where('code', $code)->exists();
    }

    /**
     * Get the distinct permission codes granted by all of the user's profiles.
     *
     * @return Collection<int, string>
     */
    public function permissionCodes(): Collection
    {
        return $this->resolvedPermissionCodes ??= Permission::query()
            ->whereHas('profiles.users', fn ($query) => $query->whereKey($this->getKey()))
            ->pluck('code');
    }

    /**
     * Determine whether any of the user's profiles grants the given permission code.
     */
    public function hasPermission(string $code): bool
    {
        return $this->permissionCodes()->contains($code);
    }

    /**
     * Forget the memoized permission codes so the next check reloads them.
     */
    public function flushPermissionCodes(): void
    {
        $this->resolvedPermissionCodes = null;
    }
}
