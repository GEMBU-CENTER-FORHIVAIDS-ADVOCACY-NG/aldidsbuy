<?php

namespace App\Models;

use App\Enums\ShopRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A Team IS a shop (one supermarket branch). Pivot/tenancy uses shop_id = teams.id. */
class Team extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /**
     * @return array<string,string>
     */
    protected function casts(): array
    {
        return [
            'tax_inclusive' => 'boolean',
            'allow_negative_stock' => 'boolean',
            'enabled_payment_methods' => 'array',
            'tax_rate_bps' => 'integer',
            'currency_decimals' => 'integer',
            'invoice_counter' => 'integer',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_user', 'team_id', 'user_id')
            ->withPivot('role')->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class, 'team_id');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(TeamInvitation::class, 'team_id');
    }

    public function roleFor(User $user): ?ShopRole
    {
        $membership = $this->memberships->firstWhere('user_id', $user->id)
            ?? $this->memberships()->where('user_id', $user->id)->first();

        return $membership ? ShopRole::fromMixed($membership->role) : null;
    }

    public function enabledPaymentMethods(): array
    {
        return $this->enabled_payment_methods ?: config('shop.payment_methods');
    }

    protected static function booted(): void
    {
        static::creating(function (Team $team) {
            if (empty($team->slug)) {
                $base = Str::slug($team->name) ?: 'shop';
                $slug = $base;
                $i = 2;
                while (static::where('slug', $slug)->exists()) {
                    $slug = $base.'-'.$i++;
                }
                $team->slug = $slug;
            }
        });
    }
}
