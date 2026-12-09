<?php

namespace App\Models;

use App\Enums\ShopRole;
use App\Notifications\ResetPassword as ResetPasswordNotification;
use App\Notifications\VerifyEmail as VerifyEmailNotification;
use App\Services\EmailOtpService;
use App\ShopContext;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** Branded OTP verification email (6-digit code, see EmailOtpService). */
    public function sendEmailVerificationNotification(): void
    {
        $code = app(EmailOtpService::class)->generate($this);
        $this->notify(new VerifyEmailNotification($code));
    }

    /** Branded (project theme) password reset email. */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_user', 'user_id', 'team_id')
            ->withPivot('role')->withTimestamps();
    }

    /** Alias: shops are teams. */
    public function shops(): BelongsToMany
    {
        return $this->teams();
    }

    public function currentTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'current_team_id');
    }

    public function currentShop(): ?Team
    {
        return app(ShopContext::class)->get() ?: app(ShopContext::class)->resolveForUser();
    }

    public function currentShopRole(): ?ShopRole
    {
        $shop = $this->currentShop();
        if (! $shop) {
            return null;
        }
        $pivot = $shop->pivot ?? null;
        // Only trust the pivot when it belongs to this user/team pair — a cached
        // Team may carry another member's pivot.
        if ($pivot && isset($pivot->role)
            && (! isset($pivot->user_id) || (int) $pivot->user_id === $this->id)
            && (! isset($pivot->team_id) || (int) $pivot->team_id === $shop->id)) {
            return ShopRole::fromMixed($pivot->role);
        }
        $membership = $shop->memberships()->where('user_id', $this->id)->first();

        return $membership ? ShopRole::fromMixed($membership->role) : null;
    }

    public function hasShopPermission(string $permission, ?Team $shop = null): bool
    {
        $shop ??= $this->currentShop();
        if (! $shop) {
            return false;
        }
        $role = $shop->id === $this->currentShop()?->id
            ? $this->currentShopRole()
            : $shop->roleFor($this);

        return $role?->allows($permission) ?? false;
    }

    /** @return string[] */
    public function currentPermissions(): array
    {
        return $this->currentShopRole()?->permissions() ?? [];
    }
}
